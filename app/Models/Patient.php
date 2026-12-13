<?php

namespace App\Models;

use App\Enums\Gender;
use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Laravel\Scout\Attributes\SearchUsingPrefix;
use Laravel\Scout\Searchable;

class Patient extends Model
{
    use HasFactory, Searchable, SoftDeletes;

    protected $fillable = [
        'first_name',
        'last_name',
        'phone',
        'email',
        'birth_date',
        'gender',
        'address',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'gender' => Gender::class,
        ];
    }

    protected function fullName(): Attribute
    {
        return Attribute::get(fn (): string => trim($this->first_name.' '.$this->last_name));
    }

    protected function age(): Attribute
    {
        return Attribute::get(fn (): ?int => $this->birth_date?->age);
    }

    protected static function booted(): void
    {
        static::saving(function (Patient $patient): void {
            $fullName = trim($patient->first_name.' '.$patient->last_name);
            $reversedName = trim($patient->last_name.' '.$patient->first_name);
            $phone = PhoneNumber::normalize((string) $patient->phone);

            $patient->search_full_name = trim($fullName.' '.$reversedName);
            $patient->search_phone_spaced = self::spacedPhone($phone);
        });

        static::updated(function (Patient $patient): void {
            if ($patient->wasChanged(['first_name', 'last_name', 'phone'])) {
                $patient->appointments()->get()->each->refreshSearchableFields();
            }
        });
    }

    public function setPhoneAttribute(string $value): void
    {
        $this->attributes['phone'] = PhoneNumber::normalize($value);
    }

    #[SearchUsingPrefix(['first_name', 'last_name'])]
    public function toSearchableArray(): array
    {
        return [
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'search_full_name' => $this->search_full_name,
            'phone' => $this->phone,
            'search_phone_spaced' => $this->search_phone_spaced,
            'email' => $this->email,
        ];
    }

    public function refreshSearchableFields(): void
    {
        $this->save();
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $phoneTerm = PhoneNumber::normalize($term);

        return $query->where(function (Builder $builder) use ($term, $phoneTerm): void {
            $builder->where('first_name', 'like', "%{$term}%")
                ->orWhere('last_name', 'like', "%{$term}%");

            if ($phoneTerm !== '') {
                $builder->orWhere('phone', 'like', "%{$phoneTerm}%");
            }
        });
    }

    private static function spacedPhone(string $phone): string
    {
        $hasLeadingPlus = str_starts_with($phone, '+');
        $digits = ltrim($phone, '+');

        if (strlen($digits) === 10) {
            $formatted = substr($digits, 0, 4).' '.substr($digits, 4, 2).' '.substr($digits, 6, 2).' '.substr($digits, 8, 2);
        } else {
            $formatted = implode(' ', str_split($digits, 3));
        }

        return ($hasLeadingPlus ? '+' : '').$formatted;
    }
}

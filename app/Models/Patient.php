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

class Patient extends Model
{
    use HasFactory, SoftDeletes;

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

    public function setPhoneAttribute(string $value): void
    {
        $this->attributes['phone'] = PhoneNumber::normalize($value);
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
}

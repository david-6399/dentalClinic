<?php

namespace App\Models;

use App\Enums\DoctorStatus;
use App\Enums\Weekday;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Laravel\Scout\Searchable;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class Doctor extends Model implements HasMedia
{
    use HasFactory, InteractsWithMedia, Searchable, SoftDeletes;

    protected $fillable = [
        'user_id',
        'name',
        'specialty',
        'email',
        'phone',
        'years_of_experience',
        'bio',
        'languages',
        'is_active',
        'sort_order',
    ];

    protected $attributes = [
        'languages' => '["fr","ar"]',
    ];

    protected function casts(): array
    {
        return [
            'languages' => 'array',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::updated(function (Doctor $doctor): void {
            if ($doctor->wasChanged('name')) {
                $doctor->appointments()->get()->each->refreshSearchableFields();
            }
        });
    }

    public function toSearchableArray(): array
    {
        return [
            'name' => $this->name,
            'specialty' => $this->specialty,
            'languages' => $this->languages,
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class);
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(DoctorSchedule::class)
            ->orderBy('weekday')
            ->orderBy('start_time');
    }

    public function worksOn(Weekday $weekday): bool
    {
        return $this->schedules()->where('weekday', $weekday->value)->exists();
    }

    public function scheduleSummary(): string
    {
        $schedules = $this->schedules;
        $defaultWeekdays = range(Weekday::sunday->value, Weekday::thursday->value);

        $matchesDefault = $schedules->count() === 10
            && $schedules->groupBy(fn (DoctorSchedule $schedule) => $schedule->weekday->value)->count() === 5;

        foreach ($defaultWeekdays as $weekday) {
            $blocks = $schedules->where('weekday.value', $weekday)->values();
            if ($blocks->count() !== 2
                || substr($blocks[0]->start_time, 0, 5) !== '09:00'
                || substr($blocks[0]->end_time, 0, 5) !== '12:00'
                || substr($blocks[1]->start_time, 0, 5) !== '13:00'
                || substr($blocks[1]->end_time, 0, 5) !== '17:00') {
                $matchesDefault = false;
                break;
            }
        }

        return $matchesDefault
            ? __('Sun-Thu 09:00-17:00')
            : __('Custom');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('doctors.deleted_at')->where('is_active', true);
    }

    public function scopeInactive(Builder $query): Builder
    {
        return $query->whereNull('doctors.deleted_at')->where('is_active', false);
    }

    public function scopeArchived(Builder $query): Builder
    {
        return $query->onlyTrashed();
    }

    public function scopeByStatus(Builder $query, DoctorStatus $status): Builder
    {
        return match ($status) {
            DoctorStatus::active => $query->active(),
            DoctorStatus::inactive => $query->inactive(),
            DoctorStatus::archived => $query->archived(),
        };
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        return $query->where(function (Builder $builder) use ($term): void {
            $builder->where('name', 'like', "%{$term}%")
                ->orWhere('specialty', 'like', "%{$term}%")
                ->orWhere('email', 'like', "%{$term}%")
                ->orWhere('phone', 'like', "%{$term}%");
        });
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('photo')
            ->singleFile()
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp'])
            ->useFallbackUrl(asset('images/doctor-placeholder.svg'))
            ->useFallbackPath(public_path('images/doctor-placeholder.svg'));
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumb')
            ->fit(Fit::Contain, 200, 200)
            ->format('webp')
            ->nonQueued();
    }

    protected function photoUrl(): Attribute
    {
        return Attribute::get(fn (): string => $this->getFirstMediaUrl('photo') ?: asset('images/doctor-placeholder.svg'));
    }

    protected function photoThumbUrl(): Attribute
    {
        return Attribute::get(fn (): string => $this->getFirstMedia('photo')
            ? $this->getFirstMediaUrl('photo', 'thumb') ?: $this->photo_url
            : asset('images/doctor-placeholder.svg'));
    }
}

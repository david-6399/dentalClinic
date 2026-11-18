<?php

namespace App\Livewire\Forms;

use App\Enums\Weekday;
use App\Http\Requests\StoreDoctorRequest;
use App\Http\Requests\UpdateDoctorRequest;
use App\Models\Doctor;
use Carbon\Carbon;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\Form;

class DoctorForm extends Form
{
    public string $name = '';

    public string $specialty = '';

    public string $email = '';

    public string $phone = '';

    public string $years_of_experience = '';

    public string $bio = '';

    public array $languages = ['fr', 'ar'];

    public bool $is_active = true;

    public ?TemporaryUploadedFile $photo = null;

    public bool $remove_photo = false;

    public array $schedules = [];

    public function rules(): array
    {
        $request = $this->getComponent()->editingId
            ? new UpdateDoctorRequest
            : new StoreDoctorRequest;

        $requestRules = $request instanceof UpdateDoctorRequest
            ? $request->rulesForDoctor($this->getComponent()->editingId)
            : $request->rules();
        $fields = [
            'name', 'specialty', 'email', 'phone', 'years_of_experience', 'bio',
            'languages', 'languages.*', 'is_active', 'photo', 'remove_photo',
            'schedules', 'schedules.*.weekday', 'schedules.*.start_time', 'schedules.*.end_time',
        ];

        return array_intersect_key($requestRules, array_flip($fields));
    }

    public function setDefaultSchedules(): void
    {
        $this->schedules = [];

        foreach (range(Weekday::sunday->value, Weekday::thursday->value) as $weekday) {
            $this->schedules[] = ['weekday' => $weekday, 'start_time' => '09:00', 'end_time' => '12:00'];
            $this->schedules[] = ['weekday' => $weekday, 'start_time' => '13:00', 'end_time' => '17:00'];
        }
    }

    public function toggleScheduleDay(int $weekday): void
    {
        if (Weekday::tryFrom($weekday) === null) {
            return;
        }

        $hasSchedule = collect($this->schedules)->contains(
            fn (array $schedule): bool => (int) $schedule['weekday'] === $weekday,
        );

        if ($hasSchedule) {
            $this->schedules = array_values(array_filter(
                $this->schedules,
                fn (array $schedule): bool => (int) $schedule['weekday'] !== $weekday,
            ));

            return;
        }

        $this->schedules[] = ['weekday' => $weekday, 'start_time' => '09:00', 'end_time' => '12:00'];
        $this->schedules[] = ['weekday' => $weekday, 'start_time' => '13:00', 'end_time' => '17:00'];
    }

    public function addScheduleBlock(int $weekday): void
    {
        if (Weekday::tryFrom($weekday) === null) {
            return;
        }

        $lastEnd = collect($this->schedules)
            ->where('weekday', $weekday)
            ->max('end_time');
        $startTime = $lastEnd === null || substr($lastEnd, 0, 5) >= '23:00'
            ? '09:00'
            : substr($lastEnd, 0, 5);
        $endTime = $lastEnd === null
            ? '10:00'
            : Carbon::createFromFormat('H:i', $startTime)->addHour()->format('H:i');

        $this->schedules[] = [
            'weekday' => $weekday,
            'start_time' => $startTime,
            'end_time' => $endTime,
        ];
    }

    public function removeScheduleBlock(int $index): void
    {
        if (! array_key_exists($index, $this->schedules)) {
            return;
        }

        unset($this->schedules[$index]);
        $this->schedules = array_values($this->schedules);
    }

    public function copyFirstWorkingDaySchedule(): void
    {
        $workingDays = collect($this->schedules)
            ->pluck('weekday')
            ->map(fn ($weekday): int => (int) $weekday)
            ->unique()
            ->sort()
            ->values();

        if ($workingDays->count() < 2) {
            return;
        }

        $firstWeekday = $workingDays->first();
        $blocks = collect($this->schedules)
            ->where('weekday', $firstWeekday)
            ->map(fn (array $schedule): array => [
                'start_time' => $schedule['start_time'],
                'end_time' => $schedule['end_time'],
            ])
            ->values();

        $this->schedules = collect($this->schedules)
            ->reject(fn (array $schedule): bool => (int) $schedule['weekday'] !== $firstWeekday)
            ->values()
            ->all();

        foreach ($workingDays->reject(fn (int $weekday): bool => $weekday === $firstWeekday) as $weekday) {
            foreach ($blocks as $block) {
                $this->schedules[] = ['weekday' => $weekday, ...$block];
            }
        }
    }

    public function setDoctor(Doctor $doctor): void
    {
        $this->fill([
            'name' => $doctor->name,
            'specialty' => $doctor->specialty,
            'email' => $doctor->email ?? '',
            'phone' => $doctor->phone ?? '',
            'years_of_experience' => (string) $doctor->years_of_experience,
            'bio' => $doctor->bio ?? '',
            'languages' => $doctor->languages ?? ['fr', 'ar'],
            'is_active' => $doctor->is_active,
            'schedules' => $doctor->schedules
                ->map(fn ($schedule): array => [
                    'weekday' => $schedule->weekday->value,
                    'start_time' => substr($schedule->start_time, 0, 5),
                    'end_time' => substr($schedule->end_time, 0, 5),
                ])
                ->all(),
        ]);
    }
}

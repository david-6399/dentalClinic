<?php

namespace App\Livewire\Forms;

use App\Enums\Weekday;
use App\Http\Requests\UpdateClinicSettingsRequest;
use App\Services\ClinicHours;
use Carbon\Carbon;
use Livewire\Form;

class ClinicSettingsForm extends Form
{
    public string $address = '';

    public string $phone = '';

    public string $email = '';

    public int $week_starts_on = Weekday::sunday->value;

    public array $schedules = [];

    public function rules(): array
    {
        if (! $this->getComponent()->canManageClinicSettings()) {
            return [];
        }

        return (new UpdateClinicSettingsRequest)->rules();
    }

    public function setSettings(array $clinic, ClinicHours $hours): void
    {
        $this->address = $clinic['address'];
        $this->phone = $clinic['phone'];
        $this->email = $clinic['email'];
        $this->week_starts_on = $hours->weekStartsOn()->value;
        $this->schedules = [];

        foreach (Weekday::cases() as $weekday) {
            foreach ($hours->blocksFor($weekday) as $block) {
                $this->schedules[] = [
                    'weekday' => $weekday->value,
                    'start_time' => $block['opens_at'],
                    'end_time' => $block['closes_at'],
                ];
            }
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
}

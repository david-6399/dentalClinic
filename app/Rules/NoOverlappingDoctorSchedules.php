<?php

namespace App\Rules;

use App\Enums\Weekday;
use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Arr;

class NoOverlappingDoctorSchedules implements DataAwareRule, ValidationRule
{
    private array $data = [];

    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! preg_match('/^schedules\.(\d+)\.start_time$/', $attribute, $matches)) {
            return;
        }

        $index = (int) $matches[1];
        $schedule = Arr::get($this->data, "schedules.{$index}");

        if (! is_array($schedule)
            || ! is_numeric($schedule['weekday'] ?? null)
            || ! isset($schedule['start_time'], $schedule['end_time'])
            || ! preg_match('/^\d{2}:\d{2}$/', (string) $schedule['start_time'])
            || ! preg_match('/^\d{2}:\d{2}$/', (string) $schedule['end_time'])) {
            return;
        }

        $weekday = Weekday::tryFrom((int) $schedule['weekday']);

        if ($weekday === null) {
            return;
        }

        foreach (Arr::get($this->data, 'schedules', []) as $otherIndex => $other) {
            if ($otherIndex === $index
                || ! is_array($other)
                || (int) ($other['weekday'] ?? -1) !== $weekday->value
                || ! isset($other['start_time'], $other['end_time'])
                || ! preg_match('/^\d{2}:\d{2}$/', (string) $other['start_time'])
                || ! preg_match('/^\d{2}:\d{2}$/', (string) $other['end_time'])) {
                continue;
            }

            if ($schedule['start_time'] < $other['end_time']
                && $other['start_time'] < $schedule['end_time']) {
                $first = $schedule['start_time'] < $other['start_time'] ? $schedule : $other;
                $second = $first === $schedule ? $other : $schedule;

                $fail(__(':weekday: :first_start-:first_end overlaps :second_start-:second_end', [
                    'weekday' => $weekday->label(),
                    'first_start' => $first['start_time'],
                    'first_end' => $first['end_time'],
                    'second_start' => $second['start_time'],
                    'second_end' => $second['end_time'],
                ]));

                return;
            }
        }
    }
}

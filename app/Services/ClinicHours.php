<?php

namespace App\Services;

use App\Enums\Weekday;
use App\Models\ClinicOpeningHour;
use App\Models\ClinicSetting;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ClinicHours
{
    /**
     * @return array<int, array{opens_at: string, closes_at: string}>
     */
    public function blocksFor(Weekday $weekday): array
    {
        return $this->allBlocks()[$weekday->value] ?? [];
    }

    public function isOpenOn(Weekday $weekday): bool
    {
        return $this->blocksFor($weekday) !== [];
    }

    /**
     * @return array<int, bool>
     */
    public function openDays(): array
    {
        $blocksByDay = $this->allBlocks();
        $openDays = [];

        foreach (Weekday::cases() as $weekday) {
            $openDays[$weekday->value] = ($blocksByDay[$weekday->value] ?? []) !== [];
        }

        return $openDays;
    }

    public function summary(): string
    {
        $blocksByDay = $this->allBlocks();
        $groups = [];
        $groupStart = null;
        $groupEnd = null;
        $groupBlocks = null;

        foreach (Weekday::cases() as $weekday) {
            $blocks = $blocksByDay[$weekday->value] ?? [];
            $sameBlocks = $groupBlocks !== null && $blocks === $groupBlocks;
            $isNextDay = $groupEnd !== null && $weekday->value === $groupEnd->value + 1;

            if ($sameBlocks && $isNextDay) {
                $groupEnd = $weekday;

                continue;
            }

            if ($groupStart !== null) {
                $groups[] = $this->formatGroup($groupStart, $groupEnd, $groupBlocks);
            }

            $groupStart = $weekday;
            $groupEnd = $weekday;
            $groupBlocks = $blocks;
        }

        if ($groupStart !== null) {
            $groups[] = $this->formatGroup($groupStart, $groupEnd, $groupBlocks);
        }

        return implode(' / ', $groups);
    }

    public function isOpenNow(): bool
    {
        $now = Carbon::now('Africa/Algiers');
        $time = $now->format('H:i:s');

        foreach ($this->blocksFor(Weekday::from($now->dayOfWeek)) as $block) {
            if ($block['opens_at'] <= $time && $block['closes_at'] > $time) {
                return true;
            }
        }

        return false;
    }

    public function weekStartsOn(): Weekday
    {
        if (! Schema::hasTable('clinic_settings')) {
            return Weekday::sunday;
        }

        $value = ClinicSetting::query()->where('key', 'week_starts_on')->first()?->value;

        return Weekday::tryFrom((int) $value) ?? Weekday::sunday;
    }

    public function coversBlock(Weekday $weekday, string $opensAt, string $closesAt): bool
    {
        $opensAt = substr($opensAt, 0, 5);
        $closesAt = substr($closesAt, 0, 5);

        foreach ($this->blocksFor($weekday) as $block) {
            if ($block['opens_at'] <= $opensAt && $block['closes_at'] >= $closesAt) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<int, array{day: string, hours: string, is_open: bool}>
     */
    public function table(): array
    {
        $blocksByDay = $this->allBlocks();

        return array_map(function (Weekday $weekday) use ($blocksByDay): array {
            $blocks = $blocksByDay[$weekday->value] ?? [];

            return [
                'day' => $weekday->label(),
                'hours' => $blocks === []
                    ? __('Closed')
                    : implode(', ', array_map(
                        fn (array $block): string => $block['opens_at'].'-'.$block['closes_at'],
                        $blocks,
                    )),
                'is_open' => $blocks !== [],
            ];
        }, Weekday::cases());
    }

    public function save(array $data): void
    {
        DB::transaction(function () use ($data): void {
            foreach (['address', 'phone', 'email'] as $key) {
                ClinicSetting::query()->updateOrCreate(
                    ['key' => $key],
                    ['value' => $data[$key]],
                );
            }

            ClinicSetting::query()->updateOrCreate(
                ['key' => 'week_starts_on'],
                ['value' => (int) $data['week_starts_on']],
            );

            ClinicOpeningHour::query()->delete();

            foreach ($data['schedules'] as $schedule) {
                ClinicOpeningHour::query()->create([
                    'weekday' => (int) $schedule['weekday'],
                    'opens_at' => $schedule['start_time'],
                    'closes_at' => $schedule['end_time'],
                ]);
            }
        });

        ClinicData::forgetCache();
    }

    /**
     * @return array<int, array<int, array{opens_at: string, closes_at: string}>>
     */
    private function allBlocks(): array
    {
        $blocks = array_fill(Weekday::sunday->value, count(Weekday::cases()), []);
        if ($this->hasDatabaseHours()) {
            
            foreach (ClinicOpeningHour::query()->orderBy('weekday')->orderBy('opens_at')->get() as $row) {
                $blocks[$row->weekday->value][] = [
                    'opens_at' => substr($row->opens_at, 0, 5),
                    'closes_at' => substr($row->closes_at, 0, 5),
                ];
            }

            return $blocks;
        }

        foreach ($this->fallbackRows() as $row) {
            $weekday = $row['weekday'];
            $blocks[$weekday->value][] = [
                'opens_at' => $row['opens_at'],
                'closes_at' => $row['closes_at'],
            ];
        }

        return $blocks;
    }

    private function hasDatabaseHours(): bool
    {
        return Schema::hasTable('clinic_settings')
            && Schema::hasTable('clinic_opening_hours')
            && ClinicSetting::query()->where('key', 'week_starts_on')->exists();
    }

    /**
     * @return array<int, array{weekday: Weekday, opens_at: string, closes_at: string}>
     */
    private function fallbackRows(): array
    {
        $path = storage_path('app/clinic.json');
        $contents = is_readable($path) ? file_get_contents($path) : false;
        $data = is_string($contents) ? json_decode($contents, true) : null;
        $hours = is_array($data) && is_array($data['clinic']['hours'] ?? null)
            ? $data['clinic']['hours']
            : [];
        $weekdays = [];

        foreach (Weekday::cases() as $weekday) {
            $weekdays[strtolower($weekday->name)] = $weekday;
        }

        $rows = [];
        foreach ($hours as $entry) {
            if (! is_array($entry)
                || ! is_string($entry['day'] ?? null)
                || ! is_string($entry['hours'] ?? null)
                || ! preg_match('/\A(\d{2}:\d{2})\s*[–—-]\s*(\d{2}:\d{2})\z/u', trim($entry['hours']), $matches)) {
                continue;
            }

            $weekday = $weekdays[strtolower($entry['day'])] ?? null;
            if ($weekday === null) {
                continue;
            }

            $rows[] = [
                'weekday' => $weekday,
                'opens_at' => $matches[1],
                'closes_at' => $matches[2],
            ];
        }

        if ($rows === []) {
            foreach (Weekday::cases() as $weekday) {
                if ($weekday === Weekday::friday) {
                    continue;
                }

                $rows[] = [
                    'weekday' => $weekday,
                    'opens_at' => '08:00',
                    'closes_at' => '18:00',
                ];
            }
        }

        return $rows;
    }

    /**
     * @param  array<int, array{opens_at: string, closes_at: string}>  $blocks
     */
    private function formatGroup(Weekday $start, Weekday $end, array $blocks): string
    {
        $days = $start === $end
            ? $start->shortLabel()
            : $start->shortLabel().'-'.$end->shortLabel();
        $hours = $blocks === []
            ? __('Closed')
            : implode(', ', array_map(
                fn (array $block): string => $block['opens_at'].'-'.$block['closes_at'],
                $blocks,
            ));

        return $days.' '.$hours;
    }
}

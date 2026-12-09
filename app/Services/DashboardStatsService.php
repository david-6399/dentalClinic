<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Patient;
use Carbon\Carbon;
use Carbon\CarbonPeriod;

class DashboardStatsService
{
    public function appointmentsPerDay(Carbon $from, Carbon $to): array
    {
        [$start, $end] = $this->dateRange($from, $to);
        $days = [];

        if ($start->greaterThan($end)) {
            return ['labels' => [], 'data' => []];
        }

        $counts = Appointment::query()
            ->whereBetween('starts_at', [$start, $end])
            ->selectRaw('DATE(starts_at) as appointment_date, COUNT(*) as total')
            ->groupByRaw('DATE(starts_at)')
            ->pluck('total', 'appointment_date');

        foreach (CarbonPeriod::create($start->copy()->startOfDay(), '1 day', $end->copy()->startOfDay()) as $date) {
            $key = $date->format('Y-m-d');
            $days[] = [
                'label' => $date->copy()->locale('fr')->isoFormat('ddd D MMM'),
                'count' => (int) $counts->get($key, 0),
            ];
        }

        return [
            'labels' => array_column($days, 'label'),
            'data' => array_column($days, 'count'),
        ];
    }

    public function statusBreakdown(Carbon $from, Carbon $to): array
    {
        [$start, $end] = $this->dateRange($from, $to);

        return Appointment::query()
            ->whereBetween('starts_at', [$start, $end])
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(static fn ($total): int => (int) $total)
            ->all();
    }

    public function topServices(Carbon $from, Carbon $to, int $limit = 5): array
    {
        if ($limit < 1) {
            return [];
        }

        [$start, $end] = $this->dateRange($from, $to);

        return Appointment::query()
            ->join('services', 'services.id', '=', 'appointments.service_id')
            ->whereBetween('appointments.starts_at', [$start, $end])
            ->select('services.id', 'services.name')
            ->selectRaw('COUNT(appointments.id) as total')
            ->groupBy('services.id', 'services.name')
            ->orderByDesc('total')
            ->limit($limit)
            ->get()
            ->map(static fn ($service): array => [
                'id' => (int) $service->id,
                'name' => $service->name,
                'count' => (int) $service->total,
            ])
            ->all();
    }

    public function bookingSources(Carbon $from, Carbon $to): array
    {
        [$start, $end] = $this->dateRange($from, $to);

        return Appointment::query()
            ->whereBetween('starts_at', [$start, $end])
            ->selectRaw('source, COUNT(*) as total')
            ->groupBy('source')
            ->pluck('total', 'source')
            ->map(static fn ($total): int => (int) $total)
            ->all();
    }

    public function kpis(): array
    {
        $now = Carbon::now(config('app.timezone'));
        $todayStart = $now->copy()->startOfDay();
        $todayEnd = $now->copy()->endOfDay();
        $monthStart = $now->copy()->startOfMonth();
        $monthEnd = $now->copy()->endOfMonth();

        $appointmentStats = Appointment::query()
            ->selectRaw(
                'SUM(CASE WHEN starts_at BETWEEN ? AND ? THEN 1 ELSE 0 END) as appointments_today,
                SUM(CASE WHEN status = ? AND source = ? THEN 1 ELSE 0 END) as pending_online_requests',
                [$todayStart, $todayEnd, 'pending', 'online'],
            )
            ->first();

        return [
            'appointments_today' => (int) $appointmentStats->appointments_today,
            'pending_online_requests' => (int) $appointmentStats->pending_online_requests,
            'new_patients_this_month' => Patient::query()
                ->whereBetween('created_at', [$monthStart, $monthEnd])
                ->count(),
        ];
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function dateRange(Carbon $from, Carbon $to): array
    {
        $timezone = config('app.timezone');

        return [
            $from->copy()->setTimezone($timezone)->startOfDay(),
            $to->copy()->setTimezone($timezone)->endOfDay(),
        ];
    }
}

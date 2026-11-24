<?php

namespace App\Services;

use App\Models\Doctor;
use App\Models\Service;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CatalogService
{
    public function paginate(array $filters = []): LengthAwarePaginator
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $active = $filters['active'] ?? null;

        return Service::query()
            ->with(['doctors' => fn (BelongsToMany $doctors) => $doctors->withTrashed()])
            ->when($search !== '', fn (Builder $query) => $query->search($search))
            ->when($active !== null && $active !== '', fn (Builder $query) => $query->where('is_active', (bool) $active))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->paginate(max(1, (int) ($filters['per_page'] ?? 10)));
    }

    public function optionsForSelect(): array
    {
        return Service::query()
            ->active()
            ->with([
                'doctors' => fn (BelongsToMany $query) => $query
                    ->active()
                    ->select('doctors.id'),
            ])
            ->orderBy('sort_order')
            ->get(['id', 'name', 'duration_minutes', 'price', 'sort_order'])
            ->map(fn (Service $service): array => [
                'id' => $service->id,
                'name' => $service->name,
                'duration_minutes' => $service->duration_minutes,
                'formatted_price' => $service->price === null
                    ? __('Sur devis')
                    : number_format($service->price, 0, ',', ' ').' DA',
                'doctor_ids' => $service->doctors->modelKeys(),
            ])
            ->all();
    }

    public function doctorsForForm(?int $serviceId = null): Collection
    {
        return Doctor::withTrashed()
            ->where(function (Builder $query) use ($serviceId): void {
                $query->where(function (Builder $active): void {
                    $active->where('is_active', true)->whereNull('deleted_at');
                });

                if ($serviceId !== null) {
                    $query->orWhereHas('services', fn (Builder $services) => $services->whereKey($serviceId));
                }
            })
            ->orderBy('name')
            ->get(['id', 'name', 'is_active', 'deleted_at']);
    }

    public function find(int $id): Service
    {
        return Service::query()
            ->with(['doctors' => fn (BelongsToMany $doctors) => $doctors->withTrashed()])
            ->findOrFail($id);
    }

    public function create(array $data): Service
    {
        return DB::transaction(function () use ($data): Service {
            $doctorIds = $data['doctor_ids'];
            $attributes = Arr::except($data, ['doctor_ids']);
            $attributes['slug'] = $this->uniqueSlug($attributes['name']);
            $attributes['sort_order'] ??= (int) (Service::query()->max('sort_order') ?? 0) + 1;

            $service = Service::query()->create($attributes);
            $service->doctors()->sync($doctorIds);

            return $service->load(['doctors' => fn (BelongsToMany $doctors) => $doctors->withTrashed()]);
        });
    }

    public function update(Service $service, array $data): Service
    {
        return DB::transaction(function () use ($service, $data): Service {
            $doctorIds = Doctor::query()
                ->active()
                ->whereKey($data['doctor_ids'])
                ->pluck('doctors.id')
                ->merge(
                    $service->doctors()->withTrashed()->where(function (Builder $doctors): void {
                        $doctors->where('is_active', false)->orWhereNotNull('doctors.deleted_at');
                    })->pluck('doctors.id'),
                )
                ->unique()
                ->values()
                ->all();
            $attributes = Arr::except($data, ['doctor_ids']);
            $attributes['slug'] = $this->uniqueSlug($attributes['name'], $service);

            $service->fill($attributes);
            $service->save();
            $service->doctors()->sync($doctorIds);

            return $service->load(['doctors' => fn (BelongsToMany $doctors) => $doctors->withTrashed()]);
        });
    }

    public function toggleActive(Service $service): Service
    {
        $service->is_active = ! $service->is_active;
        $service->save();

        return $service->fresh('doctors');
    }

    public function delete(Service $service): bool
    {
        return (bool) $service->delete();
    }

    private function uniqueSlug(string $name, ?Service $service = null): string
    {
        $baseSlug = Str::slug($name) ?: 'service';
        $slug = $baseSlug;
        $suffix = 2;

        while (Service::withTrashed()
            ->where('slug', $slug)
            ->when($service, fn (Builder $query) => $query->where('id', '!=', $service->getKey()))
            ->exists()) {
            $slug = $baseSlug.'-'.$suffix++;
        }

        return $slug;
    }
}

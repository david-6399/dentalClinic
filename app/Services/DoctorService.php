<?php

namespace App\Services;

use App\Models\Doctor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class DoctorService
{
    public function optionsForSelect(?int $serviceId = null): Collection
    {
        return Doctor::query()
            ->active()
            ->when(
                $serviceId !== null,
                fn (Builder $query) => $query->whereHas(
                    'services',
                    fn (Builder $services) => $services->whereKey($serviceId)->active(),
                ),
            )
            ->orderBy('name')
            ->get(['id', 'name', 'specialty']);
    }

    public function paginate(array $filters = []): LengthAwarePaginator
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $active = $filters['active'] ?? null;

        $query = Doctor::query()
            ->with('media')
            ->when($search !== '', fn (Builder $builder) => $builder->search($search))
            ->when($active !== null && $active !== '', fn (Builder $builder) => $builder->where('is_active', (bool) $active))
            ->orderBy('sort_order')
            ->orderBy('name');

        return $query->paginate((int) ($filters['per_page'] ?? 8));
    }

    public function create(array $data): Doctor
    {
        return DB::transaction(function () use ($data): Doctor {
            // Doctor accounts can be linked here when doctors get their own login.
            $data['user_id'] = null;
            $data['sort_order'] ??= (Doctor::max('sort_order') ?? 0) + 1;
            $data['languages'] ??= ['fr', 'ar'];
            $data['years_of_experience'] ??= 0;

            $doctor = Doctor::query()->create($this->prepareData($data));
            $this->handlePhoto($doctor, $data);

            return $doctor->fresh();
        });
    }

    public function update(Doctor $doctor, array $data): Doctor
    {
        return DB::transaction(function () use ($doctor, $data): Doctor {
            $doctor->fill($this->prepareData($data));
            $doctor->save();
            $this->handlePhoto($doctor, $data);

            return $doctor->fresh();
        });
    }

    public function toggleActive(Doctor $doctor): Doctor
    {
        $doctor->is_active = ! $doctor->is_active;
        $doctor->save();

        return $doctor->fresh();
    }

    public function delete(Doctor $doctor): bool
    {
        return (bool) $doctor->delete();
    }

    protected function prepareData(array $data): array
    {
        $allowed = Arr::except($data, ['photo', 'remove_photo']);
        $allowed['user_id'] = null;

        if (isset($allowed['languages']) && is_string($allowed['languages'])) {
            $allowed['languages'] = json_decode($allowed['languages'], true) ?? [];
        }

        if (array_key_exists('is_active', $allowed)) {
            $allowed['is_active'] = (bool) $allowed['is_active'];
        }

        if (array_key_exists('sort_order', $allowed)) {
            $allowed['sort_order'] = (int) $allowed['sort_order'];
        }

        return $allowed;
    }

    protected function handlePhoto(Doctor $doctor, array $data): void
    {
        $removePhoto = filter_var($data['remove_photo'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if ($removePhoto) {
            $doctor->clearMediaCollection('photo');

            return;
        }

        if (isset($data['photo']) && $data['photo'] instanceof UploadedFile) {
            $doctor->addMedia($data['photo'])->toMediaCollection('photo');
        }
    }
}

<?php

namespace App\Services;

use App\Models\Patient;
use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

class PatientService
{
    public function paginate(array $filters = []): LengthAwarePaginator
    {
        $search = trim((string) ($filters['search'] ?? ''));

        return Patient::query()
            ->when($search !== '', fn (Builder $query) => $query->search($search))
            ->when($filters['gender'] ?? null, fn (Builder $query, string $gender) => $query->where('gender', $gender))
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->paginate(max(1, (int) ($filters['per_page'] ?? 15)));
    }

    public function create(array $data): Patient
    {
        if (isset($data['phone']) && is_string($data['phone'])) {
            $data['phone'] = PhoneNumber::normalize($data['phone']);
        }

        return Patient::query()->create($data);
    }

    public function update(Patient $patient, array $data): Patient
    {
        if (isset($data['phone']) && is_string($data['phone'])) {
            $data['phone'] = PhoneNumber::normalize($data['phone']);
        }

        $patient->fill($data);
        $patient->save();

        return $patient->fresh();
    }

    public function delete(Patient $patient): bool
    {
        return (bool) $patient->delete();
    }

    public function findByPhone(string $phone): ?Patient
    {
        return Patient::query()
            ->where('phone', PhoneNumber::normalize($phone))
            ->first();
    }

    public function searchForSelect(string $term, int $limit = 10): Collection
    {
        $term = trim($term);

        if ($term === '' || $limit < 1) {
            return new Collection;
        }

        return Patient::query()
            ->search($term)
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->limit($limit)
            ->get(['id', 'first_name', 'last_name', 'phone', 'email', 'birth_date', 'gender']);
    }
}

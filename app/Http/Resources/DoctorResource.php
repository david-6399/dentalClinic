<?php

namespace App\Http\Resources;

use App\Enums\Language;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DoctorResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'name' => $this->name,
            'specialty' => $this->specialty,
            'email' => $this->email,
            'phone' => $this->phone,
            'years_of_experience' => (int) $this->years_of_experience,
            'bio' => $this->bio,
            'languages' => collect($this->languages ?? ['fr', 'ar'])
                ->map(fn (string $code): array => [
                    'code' => $code,
                    'label' => Language::tryFrom($code)?->label() ?? $code,
                ])
                ->values()
                ->all(),
            'is_active' => (bool) $this->is_active,
            'sort_order' => (int) $this->sort_order,
            'photo_url' => $this->photo_url,
            'photo_thumb_url' => $this->photo_thumb_url,
            'schedules' => DoctorScheduleResource::collection($this->whenLoaded('schedules')),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}

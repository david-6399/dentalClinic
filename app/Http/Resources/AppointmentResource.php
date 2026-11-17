<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AppointmentResource extends JsonResource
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
            'patient' => PatientResource::make($this->whenLoaded('patient')),
            'doctor' => DoctorResource::make($this->whenLoaded('doctor')),
            'service' => ServiceResource::make($this->whenLoaded('service')),
            'starts_at' => $this->starts_at?->toISOString(),
            'status' => $this->status,
            'source' => $this->source,
            'notes' => $this->notes,
            'cancellation_reason' => $this->cancellation_reason,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}

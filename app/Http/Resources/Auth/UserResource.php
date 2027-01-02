<?php

namespace App\Http\Resources\Auth;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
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
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role,
            'is_active' => $this->is_active,
            'last_login_at' => $this->last_login_at?->toISOString(),
            'employee' => $this->whenLoaded('employee', fn ($employee) => [
                'id' => $employee->uuid,
                'employee_number' => $employee->employee_number,
                'full_name' => $employee->full_name,
                'branch' => $employee->relationLoaded('branch') ? ($employee->branch ? [
                    'id' => $employee->branch->id,
                    'name' => $employee->branch->name,
                    'latitude' => $employee->branch->latitude,
                    'longitude' => $employee->branch->longitude,
                    'geofence_radius_meters' => $employee->branch->geofence_radius_meters,
                ] : null) : null,
                'department' => $employee->relationLoaded('department') ? ($employee->department ? [
                    'id' => $employee->department->id,
                    'name' => $employee->department->name,
                ] : null) : null,
                'position' => $employee->relationLoaded('position') ? ($employee->position ? [
                    'id' => $employee->position->id,
                    'name' => $employee->position->name,
                ] : null) : null,
            ]),
        ];
    }
}

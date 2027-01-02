<?php

namespace App\Http\Resources\Auth;

use App\Models\Employee;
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
     * @return array{
     *     id: int,
     *     name: string,
     *     email: string,
     *     role: string,
     *     is_active: bool,
     *     last_login_at: string|null,
     *     employee: array{
     *         id: string,
     *         employee_number: string,
     *         full_name: string,
     *         branch: array{id: int, name: string, latitude: float|null, longitude: float|null, geofence_radius_meters: int}|null,
     *         department: array{id: int, name: string}|null,
     *         position: array{id: int, name: string}|null
     *     }|null
     * }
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
            'employee' => $this->whenLoaded('employee', function (?Employee $employee): ?array {
                if (! $employee) {
                    return null;
                }

                $branch = $employee->relationLoaded('branch') ? $employee->branch : null;
                $department = $employee->relationLoaded('department') ? $employee->department : null;
                $position = $employee->relationLoaded('position') ? $employee->position : null;

                return [
                    'id' => $employee->uuid,
                    'employee_number' => $employee->employee_number,
                    'full_name' => $employee->full_name,
                    'branch' => $branch ? [
                        'id' => $branch->id,
                        'name' => $branch->name,
                        'latitude' => $branch->latitude !== null ? (float) $branch->latitude : null,
                        'longitude' => $branch->longitude !== null ? (float) $branch->longitude : null,
                        'geofence_radius_meters' => (int) $branch->geofence_radius_meters,
                    ] : null,
                    'department' => $department ? [
                        'id' => $department->id,
                        'name' => $department->name,
                    ] : null,
                    'position' => $position ? [
                        'id' => $position->id,
                        'name' => $position->name,
                    ] : null,
                ];
            }),
        ];
    }
}

<?php

namespace App\Http\Resources\Admin;

use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeJobHistory;
use App\Models\Position;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin EmployeeJobHistory
 */
class EmployeeJobHistoryResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array{
     *     id: int,
     *     change_type: string,
     *     effective_date: string|null,
     *     notes: string|null,
     *     branch?: array{id: int, code: string, name: string}|null,
     *     department?: array{id: int, code: string, name: string}|null,
     *     position?: array{id: int, code: string, name: string}|null,
     *     manager?: array{id: string, employee_number: string, full_name: string}|null,
     *     created_at: string|null,
     * }
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'change_type' => $this->change_type->value,
            'effective_date' => $this->effective_date?->toDateString(),
            'notes' => $this->notes,
            'branch' => $this->whenLoaded('branch', fn (Branch $branch) => [
                'id' => $branch->id,
                'code' => $branch->code,
                'name' => $branch->name,
            ]),
            'department' => $this->whenLoaded('department', fn (Department $department) => [
                'id' => $department->id,
                'code' => $department->code,
                'name' => $department->name,
            ]),
            'position' => $this->whenLoaded('position', fn (Position $position) => [
                'id' => $position->id,
                'code' => $position->code,
                'name' => $position->name,
            ]),
            'manager' => $this->whenLoaded('manager', fn (Employee $manager) => [
                'id' => $manager->uuid,
                'employee_number' => $manager->employee_number,
                'full_name' => $manager->full_name,
            ]),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}

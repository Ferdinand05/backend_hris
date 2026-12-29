<?php

namespace App\Http\Resources\Admin;

use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Employee
 */
class EmployeeResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array{
     *     id: string,
     *     user_id: int|null,
     *     has_account: bool,
     *     employee_number: string,
     *     full_name: string,
     *     nickname: string|null,
     *     nik: string|null,
     *     npwp: string|null,
     *     bpjs_kesehatan_number: string|null,
     *     bpjs_ketenagakerjaan_number: string|null,
     *     gender: string|null,
     *     birth_place: string|null,
     *     birth_date: string|null,
     *     marital_status: string|null,
     *     ptkp_status: string,
     *     phone: string|null,
     *     personal_email: string|null,
     *     address: string|null,
     *     emergency_contact_name: string|null,
     *     emergency_contact_phone: string|null,
     *     bank_name: string|null,
     *     bank_account_number: string|null,
     *     bank_account_holder: string|null,
     *     branch_id: int|null,
     *     branch?: array{id: int, code: string, name: string}|null,
     *     department_id: int|null,
     *     department?: array{id: int, code: string, name: string}|null,
     *     position_id: int|null,
     *     position?: array{id: int, code: string, name: string}|null,
     *     manager_id: string|null,
     *     manager?: array{id: string, employee_number: string, full_name: string}|null,
     *     user?: array{id: int, name: string, email: string, role: string, is_active: bool}|null,
     *     employment_status: string,
     *     join_date: string|null,
     *     resign_date: string|null,
     *     photo_path: string|null,
     *     created_at: string|null,
     *     updated_at: string|null,
     * }
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'user_id' => $this->user_id,
            'has_account' => $this->user_id !== null,
            'employee_number' => $this->employee_number,
            'full_name' => $this->full_name,
            'nickname' => $this->nickname,
            'nik' => $this->nik,
            'npwp' => $this->npwp,
            'bpjs_kesehatan_number' => $this->bpjs_kesehatan_number,
            'bpjs_ketenagakerjaan_number' => $this->bpjs_ketenagakerjaan_number,
            'gender' => $this->gender,
            'birth_place' => $this->birth_place,
            'birth_date' => $this->birth_date?->toDateString(),
            'marital_status' => $this->marital_status,
            'ptkp_status' => $this->ptkp_status,
            'phone' => $this->phone,
            'personal_email' => $this->personal_email,
            'address' => $this->address,
            'emergency_contact_name' => $this->emergency_contact_name,
            'emergency_contact_phone' => $this->emergency_contact_phone,
            'bank_name' => $this->bank_name,
            'bank_account_number' => $this->bank_account_number,
            'bank_account_holder' => $this->bank_account_holder,
            'branch_id' => $this->branch_id,
            'branch' => $this->whenLoaded('branch', fn (Branch $branch) => [
                'id' => $branch->id,
                'code' => $branch->code,
                'name' => $branch->name,
            ]),
            'department_id' => $this->department_id,
            'department' => $this->whenLoaded('department', fn (Department $department) => [
                'id' => $department->id,
                'code' => $department->code,
                'name' => $department->name,
            ]),
            'position_id' => $this->position_id,
            'position' => $this->whenLoaded('position', fn (Position $position) => [
                'id' => $position->id,
                'code' => $position->code,
                'name' => $position->name,
            ]),
            'manager_id' => $this->manager?->uuid,
            'manager' => $this->whenLoaded('manager', fn (Employee $manager) => [
                'id' => $manager->uuid,
                'employee_number' => $manager->employee_number,
                'full_name' => $manager->full_name,
            ]),
            'user' => $this->whenLoaded('user', fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'is_active' => $user->is_active,
            ]),
            'employment_status' => $this->employment_status,
            'join_date' => $this->join_date?->toDateString(),
            'resign_date' => $this->resign_date?->toDateString(),
            'photo_path' => $this->photo_path,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}

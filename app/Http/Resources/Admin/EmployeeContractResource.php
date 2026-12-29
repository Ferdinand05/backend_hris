<?php

namespace App\Http\Resources\Admin;

use App\Models\EmployeeContract;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin EmployeeContract
 */
class EmployeeContractResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array{
     *     id: int,
     *     employee_id: string,
     *     contract_number: string,
     *     contract_type: string,
     *     start_date: string|null,
     *     end_date: string|null,
     *     status: string,
     *     document_path: string|null,
     *     notes: string|null,
     *     created_at: string|null,
     *     updated_at: string|null,
     * }
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'employee_id' => $this->employee?->uuid,
            'contract_number' => $this->contract_number,
            'contract_type' => $this->contract_type->value,
            'start_date' => $this->start_date?->toDateString(),
            'end_date' => $this->end_date?->toDateString(),
            'status' => $this->status->value,
            'document_path' => $this->document_path,
            'notes' => $this->notes,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}

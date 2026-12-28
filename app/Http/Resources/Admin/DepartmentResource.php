<?php

namespace App\Http\Resources\Admin;

use App\Models\Department;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Department
 */
class DepartmentResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array{id: int, code: string, name: string, parent_id: int|null, is_active: bool, parent?: array{id: int, code: string, name: string}|null, created_at: string|null, updated_at: string|null}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'parent_id' => $this->parent_id,
            'is_active' => $this->is_active,
            'parent' => $this->whenLoaded('parent', fn (Department $parent) => [
                'id' => $parent->id,
                'code' => $parent->code,
                'name' => $parent->name,
            ]),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}

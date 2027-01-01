<?php

namespace App\Http\Resources\Admin;

use App\Models\Shift;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Shift
 */
class ShiftResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'clock_in_time' => $this->clock_in_time,
            'clock_out_time' => $this->clock_out_time,
            'break_minutes' => $this->break_minutes,
            'late_tolerance_minutes' => $this->late_tolerance_minutes,
            'early_leave_tolerance_minutes' => $this->early_leave_tolerance_minutes,
            'is_overnight' => $this->is_overnight,
            'is_active' => $this->is_active,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}

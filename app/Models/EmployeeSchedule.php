<?php

namespace App\Models;

use Database\Factories\EmployeeScheduleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $employee_id
 * @property int|null $shift_id
 * @property Carbon $schedule_date
 * @property bool $is_day_off
 * @property bool $is_wfh
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Employee $employee
 * @property-read Shift|null $shift
 */
#[Fillable([
    'employee_id',
    'shift_id',
    'schedule_date',
    'is_day_off',
    'is_wfh',
    'notes',
])]
class EmployeeSchedule extends Model
{
    /** @use HasFactory<EmployeeScheduleFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_day_off' => false,
        'is_wfh' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'schedule_date' => 'date',
            'is_day_off' => 'boolean',
            'is_wfh' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return BelongsTo<Shift, $this>
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class)->withTrashed();
    }
}

<?php

namespace App\Models;

use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use Database\Factories\AttendanceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $employee_id
 * @property int|null $shift_id
 * @property Carbon $date
 * @property Carbon|null $scheduled_clock_in
 * @property Carbon|null $scheduled_clock_out
 * @property Carbon|null $clock_in_at
 * @property Carbon|null $clock_out_at
 * @property AttendanceStatus $status
 * @property int $late_minutes
 * @property int $early_leave_minutes
 * @property int $work_minutes
 * @property AttendanceSource $source
 * @property string|null $notes
 * @property float|null $clock_in_latitude
 * @property float|null $clock_in_longitude
 * @property int|null $clock_in_distance_meters
 * @property string|null $clock_in_ip
 * @property string|null $clock_in_photo_path
 * @property float|null $clock_out_latitude
 * @property float|null $clock_out_longitude
 * @property int|null $clock_out_distance_meters
 * @property string|null $clock_out_ip
 * @property string|null $clock_out_photo_path
 * @property int|null $corrected_by
 * @property Carbon|null $corrected_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Employee $employee
 * @property-read Shift|null $shift
 * @property-read User|null $corrector
 */
#[Fillable([
    'employee_id',
    'shift_id',
    'date',
    'scheduled_clock_in',
    'scheduled_clock_out',
    'clock_in_at',
    'clock_out_at',
    'status',
    'late_minutes',
    'early_leave_minutes',
    'work_minutes',
    'source',
    'notes',
    'clock_in_latitude',
    'clock_in_longitude',
    'clock_in_distance_meters',
    'clock_in_ip',
    'clock_in_photo_path',
    'clock_out_latitude',
    'clock_out_longitude',
    'clock_out_distance_meters',
    'clock_out_ip',
    'clock_out_photo_path',
    'corrected_by',
    'corrected_at',
])]
class Attendance extends Model
{
    /** @use HasFactory<AttendanceFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => AttendanceStatus::Present->value,
        'late_minutes' => 0,
        'early_leave_minutes' => 0,
        'work_minutes' => 0,
        'source' => AttendanceSource::Web->value,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date' => 'date',
            'scheduled_clock_in' => 'datetime',
            'scheduled_clock_out' => 'datetime',
            'clock_in_at' => 'datetime',
            'clock_out_at' => 'datetime',
            'status' => AttendanceStatus::class,
            'late_minutes' => 'integer',
            'early_leave_minutes' => 'integer',
            'work_minutes' => 'integer',
            'source' => AttendanceSource::class,
            'clock_in_latitude' => 'float',
            'clock_in_longitude' => 'float',
            'clock_in_distance_meters' => 'integer',
            'clock_out_latitude' => 'float',
            'clock_out_longitude' => 'float',
            'clock_out_distance_meters' => 'integer',
            'corrected_at' => 'datetime',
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

    /**
     * @return BelongsTo<User, $this>
     */
    public function corrector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'corrected_by');
    }
}

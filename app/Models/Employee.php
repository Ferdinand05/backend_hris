<?php

namespace App\Models;

use Database\Factories\EmployeeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $uuid
 * @property int|null $user_id
 * @property string $employee_number
 * @property string $full_name
 * @property string|null $nickname
 * @property string|null $nik
 * @property string|null $npwp
 * @property string|null $bpjs_kesehatan_number
 * @property string|null $bpjs_ketenagakerjaan_number
 * @property string|null $gender
 * @property string|null $birth_place
 * @property Carbon|null $birth_date
 * @property string|null $marital_status
 * @property string $ptkp_status
 * @property string|null $phone
 * @property string|null $personal_email
 * @property string|null $address
 * @property string|null $emergency_contact_name
 * @property string|null $emergency_contact_phone
 * @property string|null $bank_name
 * @property string|null $bank_account_number
 * @property string|null $bank_account_holder
 * @property int|null $branch_id
 * @property int|null $department_id
 * @property int|null $position_id
 * @property int|null $manager_id
 * @property string $employment_status
 * @property Carbon $join_date
 * @property Carbon|null $resign_date
 * @property string|null $photo_path
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable([
    'user_id',
    'employee_number',
    'full_name',
    'nickname',
    'nik',
    'npwp',
    'bpjs_kesehatan_number',
    'bpjs_ketenagakerjaan_number',
    'gender',
    'birth_place',
    'birth_date',
    'marital_status',
    'ptkp_status',
    'phone',
    'personal_email',
    'address',
    'emergency_contact_name',
    'emergency_contact_phone',
    'bank_name',
    'bank_account_number',
    'bank_account_holder',
    'branch_id',
    'department_id',
    'position_id',
    'manager_id',
    'employment_status',
    'join_date',
    'resign_date',
    'photo_path',
])]
class Employee extends Model
{
    /** @use HasFactory<EmployeeFactory> */
    use HasFactory, SoftDeletes;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'ptkp_status' => 'TK/0',
        'employment_status' => 'permanent',
    ];

    /**
     * Generate a UUID for new employees.
     */
    protected static function booted(): void
    {
        static::creating(function (Employee $employee): void {
            if (empty($employee->uuid)) {
                $employee->uuid = (string) Str::uuid();
            }
        });
    }

    /**
     * Get the route key for the model.
     */
    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /**
     * Resolve the model route binding, avoiding PostgreSQL UUID cast errors.
     */
    public function resolveRouteBinding($value, $field = null)
    {
        $field ??= $this->getRouteKeyName();

        if ($field === 'uuid' && ! Str::isUuid((string) $value)) {
            return null;
        }

        return parent::resolveRouteBinding($value, $field);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'join_date' => 'date',
            'resign_date' => 'date',
        ];
    }

    /**
     * Get the user account linked to this employee.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the branch assigned to this employee.
     *
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Get the department assigned to this employee.
     *
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * Get the position assigned to this employee.
     *
     * @return BelongsTo<Position, $this>
     */
    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    /**
     * Get the direct manager of this employee.
     *
     * @return BelongsTo<Employee, $this>
     */
    public function manager(): BelongsTo
    {
        return $this->belongsTo(self::class, 'manager_id')->withTrashed();
    }

    /**
     * Get the employees reporting to this employee.
     *
     * @return HasMany<Employee, $this>
     */
    public function subordinates(): HasMany
    {
        return $this->hasMany(self::class, 'manager_id');
    }

    /**
     * Get the contracts belonging to this employee.
     *
     * @return HasMany<EmployeeContract, $this>
     */
    public function contracts(): HasMany
    {
        return $this->hasMany(EmployeeContract::class);
    }

    /**
     * Get the documents belonging to this employee.
     *
     * @return HasMany<EmployeeDocument, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(EmployeeDocument::class);
    }

    /**
     * Get the job histories belonging to this employee.
     *
     * @return HasMany<EmployeeJobHistory, $this>
     */
    public function jobHistories(): HasMany
    {
        return $this->hasMany(EmployeeJobHistory::class);
    }

    /**
     * Get the daily schedules belonging to this employee.
     *
     * @return HasMany<EmployeeSchedule, $this>
     */
    public function schedules(): HasMany
    {
        return $this->hasMany(EmployeeSchedule::class);
    }

    /**
     * Get the attendance records belonging to this employee.
     *
     * @return HasMany<Attendance, $this>
     */
    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }
}

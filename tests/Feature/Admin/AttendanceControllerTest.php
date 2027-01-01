<?php

namespace Tests\Feature\Admin;

use App\Enums\AttendanceSource;
use App\Enums\AttendanceStatus;
use App\Models\Attendance;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeSchedule;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAdminApi;
use Tests\TestCase;

class AttendanceControllerTest extends TestCase
{
    use InteractsWithAdminApi, RefreshDatabase;

    public function test_index_filters_recap_and_eager_loads_relations(): void
    {
        $branch = Branch::factory()->create(['name' => 'Cabang Jakarta']);
        $department = Department::factory()->create(['name' => 'HR']);
        $employee = Employee::factory()->create([
            'branch_id' => $branch->id,
            'department_id' => $department->id,
            'full_name' => 'Budi Santoso',
        ]);
        $other = Employee::factory()->create();
        $shift = Shift::factory()->create();
        $corrector = User::factory()->create(['name' => 'HR Corrector']);

        $dec = Attendance::factory()->create([
            'employee_id' => $employee->id,
            'shift_id' => $shift->id,
            'date' => '2026-12-31',
            'status' => AttendanceStatus::Present,
        ]);
        $jan = Attendance::factory()->create([
            'employee_id' => $employee->id,
            'shift_id' => $shift->id,
            'date' => '2027-01-04',
            'status' => AttendanceStatus::Late,
            'corrected_by' => $corrector->id,
            'corrected_at' => now(),
        ]);
        Attendance::factory()->create([
            'employee_id' => $other->id,
            'shift_id' => $shift->id,
            'date' => '2027-01-04',
            'status' => AttendanceStatus::Present,
        ]);
        $headers = $this->adminHeaders();

        $this->withHeaders($headers)
            ->getJson("/api/attendances?employee_id={$employee->uuid}&status=late&date_from=2027-01-01&date_to=2027-01-31")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $jan->id)
            ->assertJsonPath('data.0.employee_id', $employee->uuid)
            ->assertJsonPath('data.0.employee.full_name', 'Budi Santoso')
            ->assertJsonPath('data.0.employee.branch.name', 'Cabang Jakarta')
            ->assertJsonPath('data.0.employee.department.name', 'HR')
            ->assertJsonPath('data.0.shift.id', $shift->id)
            ->assertJsonPath('data.0.corrector.name', 'HR Corrector')
            ->assertJsonPath('data.0.status', 'late');

        $this->withHeaders($headers)
            ->getJson('/api/attendances?month=2026-12')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $dec->id);

        $this->withHeaders($headers)
            ->getJson("/api/attendances?employee_id={$employee->uuid}&month=2026-12&date_from=2027-01-01&date_to=2027-01-31")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $jan->id);

        $this->withHeaders($headers)
            ->getJson('/api/attendances?month=2027-01&branch_id='.$branch->id.'&department_id='.$department->id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $jan->id);

        $this->withHeaders($headers)
            ->getJson('/api/attendances?date_from=2027-01-10&date_to=2027-01-01')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['date_to']);
    }

    public function test_manual_creates_late_attendance_with_snapshot_and_audit(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $employee = Employee::factory()->create();
        $shift = Shift::factory()->create([
            'clock_in_time' => '08:00:00',
            'clock_out_time' => '17:00:00',
            'break_minutes' => 60,
            'late_tolerance_minutes' => 5,
        ]);
        EmployeeSchedule::factory()->create([
            'employee_id' => $employee->id,
            'shift_id' => $shift->id,
            'schedule_date' => '2027-01-04',
        ]);

        $response = $this->withHeaders($this->bearerHeaders($admin))
            ->postJson('/api/attendances/manual', [
                'employee_id' => $employee->uuid,
                'date' => '2027-01-04',
                'clock_in_at' => '2027-01-04T08:10:00+07:00',
                'clock_out_at' => '2027-01-04T17:10:00+07:00',
                'notes' => 'Koreksi mesin fingerprint',
            ]);

        $response->assertCreated()
            ->assertJsonPath('data.employee_id', $employee->uuid)
            ->assertJsonPath('data.date', '2027-01-04')
            ->assertJsonPath('data.scheduled_clock_in', '2027-01-04T08:00:00+07:00')
            ->assertJsonPath('data.scheduled_clock_out', '2027-01-04T17:00:00+07:00')
            ->assertJsonPath('data.clock_in_at', '2027-01-04T08:10:00+07:00')
            ->assertJsonPath('data.clock_out_at', '2027-01-04T17:10:00+07:00')
            ->assertJsonPath('data.status', 'late')
            ->assertJsonPath('data.late_minutes', 10)
            ->assertJsonPath('data.early_leave_minutes', 0)
            ->assertJsonPath('data.work_minutes', 480)
            ->assertJsonPath('data.source', 'manual')
            ->assertJsonPath('data.corrected_by', $admin->id)
            ->assertJsonPath('data.corrector.name', $admin->name)
            ->assertJsonPath('data.notes', 'Koreksi mesin fingerprint');

        $this->assertNotNull($response->json('data.corrected_at'));
        $this->assertDatabaseHas('attendances', [
            'employee_id' => $employee->id,
            'date' => '2027-01-04',
            'source' => AttendanceSource::Manual->value,
            'late_minutes' => 10,
        ]);
    }

    public function test_manual_non_time_status_and_cross_field_validation(): void
    {
        $headers = $this->adminHeaders();
        $employee = Employee::factory()->create();
        $shift = Shift::factory()->create();
        EmployeeSchedule::factory()->create([
            'employee_id' => $employee->id,
            'shift_id' => $shift->id,
            'schedule_date' => '2027-01-04',
        ]);

        $this->withHeaders($headers)
            ->postJson('/api/attendances/manual', [
                'employee_id' => $employee->uuid,
                'date' => '2027-01-04',
                'status' => 'leave',
                'notes' => 'Cuti tahunan',
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'leave')
            ->assertJsonPath('data.clock_in_at', null)
            ->assertJsonPath('data.late_minutes', 0)
            ->assertJsonPath('data.early_leave_minutes', 0)
            ->assertJsonPath('data.work_minutes', 0);

        $otherDate = '2027-01-05';
        EmployeeSchedule::factory()->create([
            'employee_id' => $employee->id,
            'shift_id' => $shift->id,
            'schedule_date' => $otherDate,
        ]);

        $this->withHeaders($headers)
            ->postJson('/api/attendances/manual', [
                'employee_id' => $employee->uuid,
                'date' => $otherDate,
                'clock_in_at' => '2027-01-05T08:00:00+07:00',
                'clock_out_at' => '2027-01-05T07:00:00+07:00',
                'notes' => 'Invalid',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['clock_out_at']);

        $this->withHeaders($headers)
            ->postJson('/api/attendances/manual', [
                'employee_id' => $employee->uuid,
                'date' => $otherDate,
                'clock_out_at' => '2027-01-05T17:00:00+07:00',
                'notes' => 'Invalid',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['clock_out_at']);

        $this->withHeaders($headers)
            ->postJson('/api/attendances/manual', [
                'employee_id' => $employee->uuid,
                'date' => $otherDate,
                'status' => 'present',
                'notes' => 'Invalid',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);

        $this->withHeaders($headers)
            ->postJson('/api/attendances/manual', [
                'employee_id' => $employee->uuid,
                'date' => $otherDate,
                'clock_in_at' => '2027-01-05T08:00:00+07:00',
                'status' => 'leave',
                'notes' => 'Invalid',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);

        $this->withHeaders($headers)
            ->postJson('/api/attendances/manual', [
                'employee_id' => $employee->uuid,
                'date' => '2027-01-06',
                'status' => 'absent',
                'notes' => 'Tanpa jadwal',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['date']);
    }

    public function test_patch_recalculates_ignores_immutable_fields_and_resets_non_time_status(): void
    {
        $admin = User::factory()->create(['role' => 'hr_admin', 'is_active' => true]);
        $employee = Employee::factory()->create();
        $other = Employee::factory()->create();
        $shift = Shift::factory()->create([
            'clock_in_time' => '08:00:00',
            'clock_out_time' => '17:00:00',
            'break_minutes' => 60,
            'late_tolerance_minutes' => 0,
            'early_leave_tolerance_minutes' => 0,
        ]);
        $attendance = Attendance::factory()->create([
            'employee_id' => $employee->id,
            'shift_id' => $shift->id,
            'date' => '2027-01-04',
            'scheduled_clock_in' => '2027-01-04 01:00:00',
            'scheduled_clock_out' => '2027-01-04 10:00:00',
            'clock_in_at' => '2027-01-04 01:00:00',
            'clock_out_at' => '2027-01-04 10:00:00',
            'status' => AttendanceStatus::Present,
            'source' => AttendanceSource::Web,
            'notes' => 'Lama',
        ]);
        $headers = $this->bearerHeaders($admin);

        $this->withHeaders($headers)
            ->patchJson("/api/attendances/{$attendance->id}", [
                'employee_id' => $other->uuid,
                'date' => '2027-01-10',
                'shift_id' => null,
                'scheduled_clock_in' => '2027-01-10T08:00:00+07:00',
                'clock_in_at' => '2027-01-04T08:30:00+07:00',
                'clock_out_at' => '2027-01-04T16:00:00+07:00',
                'notes' => 'Koreksi HR',
            ])
            ->assertOk()
            ->assertJsonPath('data.employee_id', $employee->uuid)
            ->assertJsonPath('data.date', '2027-01-04')
            ->assertJsonPath('data.shift_id', $shift->id)
            ->assertJsonPath('data.scheduled_clock_in', '2027-01-04T08:00:00+07:00')
            ->assertJsonPath('data.status', 'late')
            ->assertJsonPath('data.late_minutes', 30)
            ->assertJsonPath('data.early_leave_minutes', 60)
            ->assertJsonPath('data.work_minutes', 390)
            ->assertJsonPath('data.source', 'manual')
            ->assertJsonPath('data.corrected_by', $admin->id)
            ->assertJsonPath('data.notes', 'Koreksi HR');

        $this->withHeaders($headers)
            ->patchJson("/api/attendances/{$attendance->id}", [
                'status' => 'leave',
                'notes' => 'Cuti',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);

        $this->withHeaders($headers)
            ->patchJson("/api/attendances/{$attendance->id}", [
                'status' => 'leave',
                'clock_in_at' => null,
                'clock_out_at' => null,
                'notes' => 'Cuti',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'leave')
            ->assertJsonPath('data.late_minutes', 0)
            ->assertJsonPath('data.early_leave_minutes', 0)
            ->assertJsonPath('data.work_minutes', 0);

        $this->withHeaders($headers)
            ->patchJson("/api/attendances/{$attendance->id}", [
                'clock_in_at' => '2027-01-04T08:00:00+07:00',
                'notes' => 'Hadir kembali',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'present')
            ->assertJsonPath('data.late_minutes', 0);

        $this->withHeaders($headers)
            ->patchJson("/api/attendances/{$attendance->id}", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['notes']);
    }
}

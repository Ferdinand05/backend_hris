<?php

namespace Tests\Feature\Admin;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\EmployeeSchedule;
use App\Models\Shift;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAdminApi;
use Tests\TestCase;

class EmployeeScheduleControllerTest extends TestCase
{
    use InteractsWithAdminApi, RefreshDatabase;

    public function test_index_filters_and_sorts_schedules(): void
    {
        $employee = Employee::factory()->create();
        $other = Employee::factory()->create();
        $shift = Shift::factory()->create();
        $active = EmployeeSchedule::factory()->create([
            'employee_id' => $employee->id,
            'shift_id' => $shift->id,
            'schedule_date' => '2027-01-05',
        ]);
        $dayOff = EmployeeSchedule::factory()->dayOff()->create([
            'employee_id' => $employee->id,
            'schedule_date' => '2027-01-06',
        ]);
        EmployeeSchedule::factory()->create([
            'employee_id' => $other->id,
            'shift_id' => $shift->id,
            'schedule_date' => '2027-01-05',
        ]);

        $response = $this->withHeaders($this->adminHeaders())
            ->getJson("/api/employee-schedules?employee_id={$employee->uuid}&date_from=2027-01-01&date_to=2027-01-31");

        $response->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $dayOff->id)
            ->assertJsonPath('data.0.is_day_off', true)
            ->assertJsonPath('data.0.is_wfh', false)
            ->assertJsonPath('data.1.id', $active->id)
            ->assertJsonPath('data.1.employee_id', $employee->uuid)
            ->assertJsonPath('data.1.shift.id', $shift->id);

        $this->withHeaders($this->adminHeaders())
            ->getJson("/api/employee-schedules?employee_id={$employee->uuid}&is_day_off=1")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $dayOff->id);
    }

    public function test_store_creates_working_day_off_and_wfh_schedule_with_validation(): void
    {
        $employee = Employee::factory()->create();
        $shift = Shift::factory()->create();
        $inactive = Shift::factory()->create(['is_active' => false]);
        $headers = $this->adminHeaders();

        $this->withHeaders($headers)
            ->postJson('/api/employee-schedules', [
                'employee_id' => $employee->uuid,
                'schedule_date' => '2027-01-04',
                'is_day_off' => false,
                'shift_id' => $shift->id,
                'is_wfh' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('data.employee_id', $employee->uuid)
            ->assertJsonPath('data.schedule_date', '2027-01-04')
            ->assertJsonPath('data.is_day_off', false)
            ->assertJsonPath('data.is_wfh', true)
            ->assertJsonPath('data.shift.id', $shift->id);

        $this->withHeaders($headers)
            ->postJson('/api/employee-schedules', [
                'employee_id' => $employee->uuid,
                'schedule_date' => '2027-01-05',
                'is_day_off' => true,
                'shift_id' => $shift->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['shift_id']);

        $this->withHeaders($headers)
            ->postJson('/api/employee-schedules', [
                'employee_id' => $employee->uuid,
                'schedule_date' => '2027-01-05',
                'is_day_off' => false,
                'shift_id' => $inactive->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['shift_id']);

        $this->withHeaders($headers)
            ->postJson('/api/employee-schedules', [
                'employee_id' => $employee->uuid,
                'schedule_date' => '2027-01-05',
                'is_day_off' => true,
                'is_wfh' => true,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['is_wfh']);

        $this->withHeaders($headers)
            ->postJson('/api/employee-schedules', [
                'employee_id' => $employee->uuid,
                'schedule_date' => '2027-01-04',
                'is_day_off' => true,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['schedule_date']);

        $dayOff = EmployeeSchedule::factory()->dayOff()->create([
            'employee_id' => $employee->id,
            'schedule_date' => '2027-01-07',
        ]);

        $this->withHeaders($headers)
            ->putJson("/api/employee-schedules/{$dayOff->id}", [
                'is_day_off' => false,
                'shift_id' => $shift->id,
                'is_wfh' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.is_day_off', false)
            ->assertJsonPath('data.is_wfh', true);

        $this->withHeaders($headers)
            ->putJson("/api/employee-schedules/{$dayOff->id}", [
                'is_day_off' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.shift_id', null)
            ->assertJsonPath('data.is_day_off', true)
            ->assertJsonPath('data.is_wfh', false);
    }

    public function test_update_and_delete_are_blocked_when_attendance_exists(): void
    {
        $employee = Employee::factory()->create();
        $shift = Shift::factory()->create();
        $schedule = EmployeeSchedule::factory()->create([
            'employee_id' => $employee->id,
            'shift_id' => $shift->id,
            'schedule_date' => '2027-01-04',
        ]);
        Attendance::factory()->create([
            'employee_id' => $employee->id,
            'shift_id' => $shift->id,
            'date' => '2027-01-04',
        ]);
        $headers = $this->adminHeaders();

        $this->withHeaders($headers)
            ->putJson("/api/employee-schedules/{$schedule->id}", [
                'notes' => 'Ubah',
            ])
            ->assertUnprocessable();

        $this->withHeaders($headers)
            ->deleteJson("/api/employee-schedules/{$schedule->id}")
            ->assertUnprocessable();

        $other = EmployeeSchedule::factory()->create([
            'employee_id' => $employee->id,
            'shift_id' => $shift->id,
            'schedule_date' => '2027-01-05',
        ]);

        $this->withHeaders($headers)
            ->deleteJson("/api/employee-schedules/{$other->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('employee_schedules', ['id' => $other->id]);
    }

    public function test_batch_upserts_range_with_work_days_and_wfh_and_blocks_conflicts(): void
    {
        $employee = Employee::factory()->create();
        $shift = Shift::factory()->create();
        $headers = $this->adminHeaders();

        EmployeeSchedule::factory()->create([
            'employee_id' => $employee->id,
            'shift_id' => $shift->id,
            'schedule_date' => '2027-01-06',
        ]);

        $this->withHeaders($headers)
            ->postJson('/api/employee-schedules/batch', [
                'employee_id' => $employee->uuid,
                'start_date' => '2027-01-04',
                'end_date' => '2027-01-10',
                'shift_id' => $shift->id,
                'work_days' => [1, 2, 3, 4, 5],
                'is_wfh' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.affected', 7);

        $this->assertDatabaseHas('employee_schedules', [
            'employee_id' => $employee->id,
            'schedule_date' => '2027-01-04',
            'shift_id' => $shift->id,
            'is_day_off' => false,
            'is_wfh' => true,
        ]);
        $this->assertDatabaseHas('employee_schedules', [
            'employee_id' => $employee->id,
            'schedule_date' => '2027-01-09',
            'shift_id' => null,
            'is_day_off' => true,
            'is_wfh' => false,
        ]);

        Attendance::factory()->create([
            'employee_id' => $employee->id,
            'shift_id' => $shift->id,
            'date' => '2027-01-08',
        ]);

        $this->withHeaders($headers)
            ->postJson('/api/employee-schedules/batch', [
                'employee_id' => $employee->uuid,
                'start_date' => '2027-01-04',
                'end_date' => '2027-01-10',
                'shift_id' => $shift->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['conflicts'])
            ->assertJsonPath('errors.conflicting_dates.0', '2027-01-08');
    }
}

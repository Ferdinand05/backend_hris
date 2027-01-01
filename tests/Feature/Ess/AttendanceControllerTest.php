<?php

namespace Tests\Feature\Ess;

use App\Enums\AttendanceStatus;
use App\Models\Attendance;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\EmployeeSchedule;
use App\Models\Shift;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AttendanceControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_today_shows_schedule_info_and_wfh_flag(): void
    {
        $this->setNow('2027-01-04 07:00:00');
        [$user, $employee] = $this->employeeUser();
        $branch = Branch::factory()->create([
            'latitude' => -6.2,
            'longitude' => 106.8,
            'geofence_radius_meters' => 100,
        ]);
        $employee->update(['branch_id' => $branch->id]);
        $headers = $this->bearerHeaders($user);

        $this->withHeaders($headers)
            ->getJson('/api/attendances/today')
            ->assertOk()
            ->assertJsonPath('data.date', '2027-01-04')
            ->assertJsonPath('data.attendance', null)
            ->assertJsonPath('data.shift', null)
            ->assertJsonPath('data.scheduled_clock_in', null)
            ->assertJsonPath('data.scheduled_clock_out', null)
            ->assertJsonPath('data.is_wfh', false)
            ->assertJsonPath('data.can_clock_in', false)
            ->assertJsonPath('data.message', 'Jadwal shift belum diatur');

        $shift = Shift::factory()->create([
            'clock_in_time' => '08:00:00',
            'clock_out_time' => '17:00:00',
        ]);
        EmployeeSchedule::factory()->wfh()->create([
            'employee_id' => $employee->id,
            'shift_id' => $shift->id,
            'schedule_date' => '2027-01-04',
        ]);

        $this->withHeaders($headers)
            ->getJson('/api/attendances/today')
            ->assertOk()
            ->assertJsonPath('data.attendance', null)
            ->assertJsonPath('data.shift.id', $shift->id)
            ->assertJsonPath('data.scheduled_clock_in', '2027-01-04T08:00:00+07:00')
            ->assertJsonPath('data.scheduled_clock_out', '2027-01-04T17:00:00+07:00')
            ->assertJsonPath('data.is_wfh', true)
            ->assertJsonPath('data.can_clock_in', true)
            ->assertJsonPath('data.message', null);
    }

    public function test_today_falls_back_to_open_overnight_session(): void
    {
        $this->setNow('2027-01-05 05:00:00');
        [$user, $employee] = $this->employeeUser();
        $shift = Shift::factory()->create([
            'clock_in_time' => '22:00:00',
            'clock_out_time' => '06:00:00',
            'is_overnight' => true,
        ]);
        EmployeeSchedule::factory()->create([
            'employee_id' => $employee->id,
            'shift_id' => $shift->id,
            'schedule_date' => '2027-01-04',
        ]);
        $attendance = Attendance::factory()->create([
            'employee_id' => $employee->id,
            'shift_id' => $shift->id,
            'date' => '2027-01-04',
            'scheduled_clock_in' => '2027-01-04 15:00:00',
            'scheduled_clock_out' => '2027-01-04 23:00:00',
            'clock_in_at' => '2027-01-04 15:00:00',
            'status' => AttendanceStatus::Present,
        ]);

        $this->withHeaders($this->bearerHeaders($user))
            ->getJson('/api/attendances/today')
            ->assertOk()
            ->assertJsonPath('data.date', '2027-01-05')
            ->assertJsonPath('data.attendance.id', $attendance->id)
            ->assertJsonPath('data.attendance.date', '2027-01-04')
            ->assertJsonPath('data.can_clock_in', false)
            ->assertJsonPath('data.message', 'Masih ada sesi absensi terbuka.');
    }

    public function test_clock_in_wfo_requires_radius_and_selfie_and_calculates_late(): void
    {
        $this->setNow('2027-01-04 08:10:00');
        Storage::fake('r2');
        [$user, $employee] = $this->employeeUser();
        $branch = Branch::factory()->create([
            'latitude' => -6.2,
            'longitude' => 106.8,
            'geofence_radius_meters' => 100,
        ]);
        $employee->update(['branch_id' => $branch->id]);
        $shift = Shift::factory()->create([
            'clock_in_time' => '08:00:00',
            'clock_out_time' => '17:00:00',
            'late_tolerance_minutes' => 5,
        ]);
        EmployeeSchedule::factory()->create([
            'employee_id' => $employee->id,
            'shift_id' => $shift->id,
            'schedule_date' => '2027-01-04',
        ]);
        $headers = $this->bearerHeaders($user);

        $this->withHeaders($headers)
            ->postJson('/api/attendances/clock-in', [
                'latitude' => -6.3,
                'longitude' => 106.8,
                'selfie' => UploadedFile::fake()->image('selfie.jpg', 200, 200),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['latitude']);

        $this->withHeaders($headers)
            ->postJson('/api/attendances/clock-in', [
                'latitude' => -6.2,
                'longitude' => 106.8,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['selfie']);

        $this->assertDatabaseCount('attendances', 0);

        $response = $this->withHeaders($headers)
            ->postJson('/api/attendances/clock-in', [
                'latitude' => -6.2,
                'longitude' => 106.8,
                'selfie' => UploadedFile::fake()->image('selfie.jpg', 200, 200),
            ]);

        $response->assertCreated()
            ->assertJsonPath('data.status', 'late')
            ->assertJsonPath('data.late_minutes', 10)
            ->assertJsonPath('data.source', 'web')
            ->assertJsonPath('data.scheduled_clock_in', '2027-01-04T08:00:00+07:00')
            ->assertJsonPath('data.scheduled_clock_out', '2027-01-04T17:00:00+07:00')
            ->assertJsonPath('data.clock_in_distance_meters', 0)
            ->assertJsonPath('data.clock_out_at', null);

        $path = $response->json('data.clock_in_photo_path');
        $this->assertNotNull($path);
        Storage::disk('r2')->assertExists($path);
        $this->assertStringStartsWith("attendances/{$employee->uuid}/", $path);

        $this->withHeaders($headers)
            ->postJson('/api/attendances/clock-in', [
                'latitude' => -6.2,
                'longitude' => 106.8,
                'selfie' => UploadedFile::fake()->image('selfie.jpg', 200, 200),
            ])
            ->assertUnprocessable();

        $this->assertDatabaseCount('attendances', 1);
    }

    public function test_clock_in_wfh_skips_coordinates_and_requires_selfie(): void
    {
        $this->setNow('2027-01-04 08:00:00');
        Storage::fake('r2');
        [$user, $employee] = $this->employeeUser();
        $shift = Shift::factory()->create([
            'clock_in_time' => '08:00:00',
            'clock_out_time' => '17:00:00',
        ]);
        EmployeeSchedule::factory()->wfh()->create([
            'employee_id' => $employee->id,
            'shift_id' => $shift->id,
            'schedule_date' => '2027-01-04',
        ]);
        $headers = $this->bearerHeaders($user);

        $this->withHeaders($headers)
            ->postJson('/api/attendances/clock-in', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['selfie']);

        $this->withHeaders($headers)
            ->postJson('/api/attendances/clock-in', [
                'selfie' => UploadedFile::fake()->image('selfie.png', 200, 200),
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'present')
            ->assertJsonPath('data.late_minutes', 0)
            ->assertJsonPath('data.clock_in_latitude', null)
            ->assertJsonPath('data.clock_in_longitude', null)
            ->assertJsonPath('data.clock_in_distance_meters', null);
    }

    public function test_clock_in_blocked_for_day_off_holiday_and_inactive_shift(): void
    {
        $this->setNow('2027-01-04 08:00:00');
        Storage::fake('r2');

        [$user, $employee] = $this->employeeUser();
        $shift = Shift::factory()->create();
        EmployeeSchedule::factory()->dayOff()->create([
            'employee_id' => $employee->id,
            'schedule_date' => '2027-01-04',
        ]);

        $this->withHeaders($this->bearerHeaders($user))
            ->postJson('/api/attendances/clock-in', [
                'selfie' => UploadedFile::fake()->image('selfie.jpg', 200, 200),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['schedule']);

        [$holidayUser, $holidayEmployee] = $this->employeeUser();
        EmployeeSchedule::factory()->create([
            'employee_id' => $holidayEmployee->id,
            'shift_id' => $shift->id,
            'schedule_date' => '2027-01-04',
        ]);
        DB::table('holidays')->insert([
            'name' => 'Libur Nasional',
            'holiday_date' => '2027-01-04',
            'holiday_type' => 'national',
            'is_paid' => true,
        ]);

        $this->withHeaders($this->bearerHeaders($holidayUser))
            ->postJson('/api/attendances/clock-in', [
                'selfie' => UploadedFile::fake()->image('selfie.jpg', 200, 200),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['date']);

        [$inactiveUser, $inactiveEmployee] = $this->employeeUser();
        $inactiveShift = Shift::factory()->create(['is_active' => false]);
        EmployeeSchedule::factory()->create([
            'employee_id' => $inactiveEmployee->id,
            'shift_id' => $inactiveShift->id,
            'schedule_date' => '2027-01-04',
        ]);

        $this->withHeaders($this->bearerHeaders($inactiveUser))
            ->postJson('/api/attendances/clock-in', [
                'selfie' => UploadedFile::fake()->image('selfie.jpg', 200, 200),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['shift']);

        $this->assertDatabaseCount('attendances', 0);
    }

    public function test_clock_out_uses_overnight_open_session_and_calculates_minutes(): void
    {
        $this->setNow('2027-01-05 05:00:00');
        [$user, $employee] = $this->employeeUser();
        $branch = Branch::factory()->create([
            'latitude' => -6.2,
            'longitude' => 106.8,
            'geofence_radius_meters' => 100,
        ]);
        $employee->update(['branch_id' => $branch->id]);
        $shift = Shift::factory()->create([
            'clock_in_time' => '22:00:00',
            'clock_out_time' => '06:00:00',
            'break_minutes' => 60,
            'early_leave_tolerance_minutes' => 0,
            'is_overnight' => true,
        ]);
        EmployeeSchedule::factory()->create([
            'employee_id' => $employee->id,
            'shift_id' => $shift->id,
            'schedule_date' => '2027-01-04',
        ]);
        $attendance = Attendance::factory()->create([
            'employee_id' => $employee->id,
            'shift_id' => $shift->id,
            'date' => '2027-01-04',
            'scheduled_clock_in' => '2027-01-04 15:00:00',
            'scheduled_clock_out' => '2027-01-04 23:00:00',
            'clock_in_at' => '2027-01-04 15:00:00',
            'status' => AttendanceStatus::Present,
        ]);
        $headers = $this->bearerHeaders($user);

        $this->withHeaders($headers)
            ->postJson('/api/attendances/clock-out', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['latitude']);

        $this->withHeaders($headers)
            ->postJson('/api/attendances/clock-out', [
                'latitude' => -6.2,
                'longitude' => 106.8,
            ])
            ->assertOk()
            ->assertJsonPath('data.id', $attendance->id)
            ->assertJsonPath('data.clock_out_at', '2027-01-05T05:00:00+07:00')
            ->assertJsonPath('data.early_leave_minutes', 60)
            ->assertJsonPath('data.work_minutes', 360)
            ->assertJsonPath('data.clock_out_distance_meters', 0)
            ->assertJsonPath('data.clock_out_photo_path', null);

        $this->withHeaders($headers)
            ->postJson('/api/attendances/clock-out', [
                'latitude' => -6.2,
                'longitude' => 106.8,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['attendance']);
    }

    public function test_clock_out_wfh_does_not_require_coordinates(): void
    {
        $this->setNow('2027-01-05 17:00:00');
        [$user, $employee] = $this->employeeUser();
        $shift = Shift::factory()->create([
            'clock_in_time' => '08:00:00',
            'clock_out_time' => '17:00:00',
        ]);
        EmployeeSchedule::factory()->wfh()->create([
            'employee_id' => $employee->id,
            'shift_id' => $shift->id,
            'schedule_date' => '2027-01-05',
        ]);
        $attendance = Attendance::factory()->create([
            'employee_id' => $employee->id,
            'shift_id' => $shift->id,
            'date' => '2027-01-05',
            'scheduled_clock_in' => '2027-01-05 01:00:00',
            'scheduled_clock_out' => '2027-01-05 10:00:00',
            'clock_in_at' => '2027-01-05 01:00:00',
            'status' => AttendanceStatus::Present,
        ]);

        $this->withHeaders($this->bearerHeaders($user))
            ->postJson('/api/attendances/clock-out', [])
            ->assertOk()
            ->assertJsonPath('data.id', $attendance->id)
            ->assertJsonPath('data.clock_out_latitude', null)
            ->assertJsonPath('data.clock_out_distance_meters', null)
            ->assertJsonPath('data.work_minutes', 480);
    }

    public function test_admin_without_employee_cannot_use_ess_endpoints(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);

        $this->withHeaders($this->bearerHeaders($admin))
            ->getJson('/api/attendances/today')
            ->assertUnprocessable();
    }

    private function setNow(string $localDateTime): void
    {
        $now = CarbonImmutable::parse($localDateTime, 'Asia/Jakarta');
        CarbonImmutable::setTestNow($now);
        Carbon::setTestNow($now);
        $this->travelTo($now);
    }

    /**
     * @return array{0: User, 1: Employee}
     */
    private function employeeUser(): array
    {
        $user = User::factory()->create([
            'role' => 'employee',
            'is_active' => true,
        ]);
        $employee = Employee::factory()->create([
            'user_id' => $user->id,
        ]);

        return [$user, $employee];
    }

    /**
     * @return array<string, string>
     */
    private function bearerHeaders(User $user): array
    {
        $this->app['auth']->forgetGuards();

        return ['Authorization' => 'Bearer '.$user->createToken('api-token')->plainTextToken];
    }
}

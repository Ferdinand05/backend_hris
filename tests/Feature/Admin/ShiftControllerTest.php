<?php

namespace Tests\Feature\Admin;

use App\Models\Attendance;
use App\Models\EmployeeSchedule;
use App\Models\Shift;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithAdminApi;
use Tests\TestCase;

class ShiftControllerTest extends TestCase
{
    use InteractsWithAdminApi, RefreshDatabase;

    public function test_index_filters_is_active_sorts_by_name_and_paginates(): void
    {
        Shift::factory()->create(['code' => 'S-Z', 'name' => 'Shift Zeta', 'is_active' => true]);
        Shift::factory()->create(['code' => 'S-A', 'name' => 'Shift Alpha', 'is_active' => true]);
        Shift::factory()->create(['code' => 'S-I', 'name' => 'Shift Inactive', 'is_active' => false]);

        $response = $this->withHeaders($this->adminHeaders())
            ->getJson('/api/shifts?is_active=1&per_page=1');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Shift Alpha')
            ->assertJsonPath('meta.total', 2);

        $this->withHeaders($this->adminHeaders())
            ->getJson('/api/shifts?per_page=101')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['per_page']);
    }

    public function test_store_normalizes_time_and_derives_overnight(): void
    {
        $response = $this->withHeaders($this->adminHeaders())
            ->postJson('/api/shifts', [
                'code' => 'NIGHT-1',
                'name' => 'Shift Malam',
                'clock_in_time' => '22:00',
                'clock_out_time' => '06:00',
                'late_tolerance_minutes' => 10,
            ]);

        $response->assertCreated()
            ->assertJsonPath('data.code', 'NIGHT-1')
            ->assertJsonPath('data.clock_in_time', '22:00:00')
            ->assertJsonPath('data.clock_out_time', '06:00:00')
            ->assertJsonPath('data.break_minutes', 60)
            ->assertJsonPath('data.late_tolerance_minutes', 10)
            ->assertJsonPath('data.is_overnight', true)
            ->assertJsonPath('data.is_active', true);

        $this->assertDatabaseHas('shifts', [
            'code' => 'NIGHT-1',
            'break_minutes' => 60,
            'is_overnight' => true,
        ]);
    }

    public function test_store_validates_unique_code_and_time_format(): void
    {
        Shift::factory()->create(['code' => 'DUP']);

        $this->withHeaders($this->adminHeaders())
            ->postJson('/api/shifts', [
                'code' => 'DUP',
                'name' => 'Shift',
                'clock_in_time' => '25:00',
                'clock_out_time' => '8:00',
                'break_minutes' => -1,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code', 'clock_in_time', 'clock_out_time', 'break_minutes']);
    }

    public function test_update_recalculates_overnight_and_keeps_attendance_snapshot(): void
    {
        $shift = Shift::factory()->create([
            'clock_in_time' => '08:00:00',
            'clock_out_time' => '17:00:00',
            'is_overnight' => false,
        ]);
        $attendance = Attendance::factory()->create([
            'shift_id' => $shift->id,
            'scheduled_clock_in' => '2027-01-04 01:00:00',
            'scheduled_clock_out' => '2027-01-04 10:00:00',
        ]);

        $this->withHeaders($this->adminHeaders())
            ->putJson("/api/shifts/{$shift->id}", [
                'clock_in_time' => '22:00',
                'clock_out_time' => '06:00',
            ])
            ->assertOk()
            ->assertJsonPath('data.clock_in_time', '22:00:00')
            ->assertJsonPath('data.is_overnight', true);

        $attendance->refresh();
        $this->assertSame('2027-01-04 01:00:00', $attendance->scheduled_clock_in->toDateTimeString());
        $this->assertSame('2027-01-04 10:00:00', $attendance->scheduled_clock_out->toDateTimeString());
    }

    public function test_destroy_blocks_active_schedule_and_soft_deletes_unused_shift(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-04 10:00:00', 'Asia/Jakarta'));

        $used = Shift::factory()->create();
        EmployeeSchedule::factory()->create([
            'shift_id' => $used->id,
            'schedule_date' => '2027-01-04',
        ]);

        $this->withHeaders($this->adminHeaders())
            ->deleteJson("/api/shifts/{$used->id}")
            ->assertUnprocessable();

        $this->assertNotSoftDeleted($used);

        $unused = Shift::factory()->create();

        $this->withHeaders($this->adminHeaders())
            ->deleteJson("/api/shifts/{$unused->id}")
            ->assertNoContent();

        $this->assertSoftDeleted($unused);

        $pastOnly = Shift::factory()->create();
        EmployeeSchedule::factory()->create([
            'shift_id' => $pastOnly->id,
            'schedule_date' => '2027-01-03',
        ]);

        $this->withHeaders($this->adminHeaders())
            ->deleteJson("/api/shifts/{$pastOnly->id}")
            ->assertNoContent();

        $this->assertSoftDeleted($pastOnly);
    }
}

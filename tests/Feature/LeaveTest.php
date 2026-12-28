<?php

namespace Tests\Feature;

use App\Models\AttendanceDaily;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Services\AttendanceService;
use App\Services\PayrollService;
use Tests\HrmsTestCase;

/** July 2026: the 1st is a Wednesday; weekends are 4-5, 11-12, 18-19 and 25-26. */
class LeaveTest extends HrmsTestCase
{
    private Employee $e;

    private User $hr;

    protected function setUp(): void
    {
        parent::setUp();
        $this->e = $this->employee();
        $this->hr = $this->user('hr');
        $this->setBalance($this->e, 12);
    }

    private function approve(array $body = [])
    {
        return $this->as($this->hr)->putJson('/api/leave/requests/'.$this->lastLeave($this->e)->id.'/approve', $body);
    }

    private function cancel(?User $as = null)
    {
        return $this->as($as ?? $this->hr)->postJson('/api/leave/requests/'.$this->lastLeave($this->e)->id.'/cancel', ['reason' => 'Plans changed']);
    }

    public function test_weekly_offs_and_holidays_are_not_charged(): void
    {
        Holiday::create(['name' => 'Test Holiday', 'date' => '2026-07-20', 'type' => 'national']);

        // Friday to Tuesday, with a weekend and a Monday holiday inside.
        $this->applyLeave($this->e, '2026-07-17', '2026-07-21')->assertCreated();
        $this->assertEquals(2, $this->lastLeave($this->e)->days);
        $this->approve()->assertOk();

        $this->assertSame(2.0, $this->used($this->e));
        $this->assertSame(['2026-07-17', '2026-07-21'], AttendanceDaily::orderBy('attendance_date')->get()->map(fn ($d) => $d->attendance_date->format('Y-m-d'))->all());
        $this->applyLeave($this->e, '2026-07-25', '2026-07-26')->assertUnprocessable()->assertJsonValidationErrors('from_date');
    }

    public function test_balance_cannot_be_exceeded_without_an_exception(): void
    {
        $this->setBalance($this->e, 2);

        $this->applyLeave($this->e, '2026-07-20', '2026-07-22')->assertUnprocessable()->assertJsonValidationErrors('leave_type_id');
        $this->assertSame(0, LeaveRequest::count());

        // Pending requests count towards the balance.
        $this->applyLeave($this->e, '2026-07-20', '2026-07-21')->assertCreated();
        $this->applyLeave($this->e, '2026-07-22', '2026-07-22')->assertUnprocessable();

        // Unpaid leave is not limited.
        $this->applyLeave($this->e, '2026-07-22', '2026-07-24', ['leave_type_id' => $this->leaveType(false)->id])->assertCreated();
    }

    public function test_an_exception_needs_authority_and_a_reason(): void
    {
        $manager = $this->employee('MG', [], 'manager');
        $this->e->update(['manager_id' => $manager->id]);
        $this->setBalance($this->e, 1);
        $this->applyLeave($this->e, '2026-07-20', '2026-07-22', ['exception_requested' => true])->assertCreated();
        $url = '/api/leave/requests/'.$this->lastLeave($this->e)->id.'/approve';

        $this->as($manager->user)->putJson($url)->assertUnprocessable();
        $this->as($manager->user)->putJson($url, ['override_reason' => 'ok'])->assertForbidden();
        $this->approve()->assertUnprocessable()->assertJsonValidationErrors('override_reason');
        $this->assertSame(0.0, $this->used($this->e));

        $this->approve(['override_reason' => 'Medical emergency'])->assertOk();
        $this->assertSame(3.0, $this->used($this->e));
        $this->assertSame('Medical emergency', AuditLog::where('action', 'leave.approved')->value('reason'));
    }

    public function test_overlapping_requests_are_refused(): void
    {
        $this->applyLeave($this->e, '2026-07-20', '2026-07-22')->assertCreated();

        foreach ([['2026-07-22', '2026-07-23'], ['2026-07-16', '2026-07-20'], ['2026-07-21', '2026-07-21'], ['2026-07-16', '2026-07-24']] as [$from, $to]) {
            $this->applyLeave($this->e, $from, $to)->assertUnprocessable()->assertJsonValidationErrors('from_date');
        }

        $this->applyLeave($this->e, '2026-07-23', '2026-07-23')->assertCreated();
        $this->cancel($this->e->user)->assertOk();
        $this->applyLeave($this->e, '2026-07-23', '2026-07-23')->assertCreated();
    }

    public function test_approving_or_cancelling_twice_never_double_counts(): void
    {
        $this->applyLeave($this->e, '2026-07-20', '2026-07-22')->assertCreated();

        $this->approve()->assertOk();
        $this->approve()->assertUnprocessable();
        $this->assertSame(3.0, $this->used($this->e));

        $this->cancel()->assertOk();
        $this->cancel()->assertUnprocessable();
        $this->approve()->assertUnprocessable();
        $this->assertSame(0.0, $this->used($this->e));
        $this->assertSame(0, AttendanceDaily::count());
        $this->assertSame('cancelled', $this->lastLeave($this->e)->status);
    }

    public function test_an_approved_request_is_cancelled_not_rejected(): void
    {
        $this->applyLeave($this->e, '2026-07-20', '2026-07-20');
        $this->approve()->assertOk();

        $this->as($this->hr)->putJson('/api/leave/requests/'.$this->lastLeave($this->e)->id.'/reject')->assertUnprocessable();
        $this->assertSame(1.0, $this->used($this->e));
        // The employee cannot cancel it once approved.
        $this->cancel($this->e->user)->assertForbidden();
    }

    public function test_cancelling_brings_back_the_earlier_attendance(): void
    {
        $this->punch($this->e, '2026-07-13 09:00', '2026-07-13 18:00');
        app(AttendanceService::class)->rebuildDaily($this->e->id, '2026-07-13');
        $corrected = AttendanceDaily::create(['employee_id' => $this->e->id, 'attendance_date' => '2026-07-14', 'status' => 'wfh', 'is_corrected' => true, 'corrected_by' => $this->hr->id, 'remarks' => 'Agreed', 'punch_count' => 0]);

        $this->applyLeave($this->e, '2026-07-13', '2026-07-15')->assertCreated();
        $this->approve()->assertOk();
        $this->assertSame(['leave', 'leave', 'leave'], AttendanceDaily::pluck('status')->all());

        $this->cancel()->assertOk();
        $this->assertSame('present', $this->day($this->e, '2026-07-13')->status);
        $this->assertSame('09:00', $this->day($this->e, '2026-07-13')->check_in->format('H:i'));
        $back = $corrected->fresh();
        $this->assertSame(['wfh', true, 'Agreed', $this->hr->id], [$back->status, $back->is_corrected, $back->remarks, $back->corrected_by]);
        $this->assertNull($this->day($this->e, '2026-07-15'));
    }

    public function test_half_day_leave_keeps_punches_imported_before_or_after(): void
    {
        $half = ['is_half_day' => true, 'half_day_type' => 'second_half'];

        // Approved first, punches imported later.
        $this->applyLeave($this->e, '2026-07-13', '2026-07-13', $half)->assertCreated();
        $this->approve()->assertOk();
        $this->punch($this->e, '2026-07-13 09:00', '2026-07-13 13:00');
        app(AttendanceService::class)->rebuildDaily($this->e->id, '2026-07-13');

        // Punches imported first, approved later.
        $this->punch($this->e, '2026-07-14 09:00', '2026-07-14 13:00');
        app(AttendanceService::class)->rebuildDaily($this->e->id, '2026-07-14');
        $this->applyLeave($this->e, '2026-07-14', '2026-07-14', $half)->assertCreated();
        $this->approve()->assertOk();

        foreach (['2026-07-13', '2026-07-14'] as $date) {
            $day = $this->day($this->e, $date);
            $this->assertSame(['half_day', '09:00', '13:00', 2, 240], [$day->status, $day->check_in->format('H:i'), $day->check_out->format('H:i'), $day->punch_count, (int) $day->total_work_minutes], $date);
        }

        $this->assertSame(1.0, $this->used($this->e));
        $this->cancel()->assertOk();
        $this->assertSame('present', $this->day($this->e, '2026-07-14')->status);
        $this->assertSame(0.5, $this->used($this->e));
    }

    public function test_leave_across_new_year_uses_each_years_balance(): void
    {
        $this->at('2026-12-20 10:00');
        $this->setBalance($this->e, 12, 2027);

        // Tue 29 Dec to Mon 4 Jan: 3 working days in 2026 and 2 in 2027.
        $this->applyLeave($this->e, '2026-12-29', '2027-01-04')->assertCreated();
        $this->approve()->assertOk();
        $this->assertSame([3.0, 2.0], [$this->used($this->e, 2026), $this->used($this->e, 2027)]);

        $this->cancel()->assertOk();
        $this->assertSame([0.0, 0.0], [$this->used($this->e, 2026), $this->used($this->e, 2027)]);
    }

    public function test_leave_in_a_locked_month_cannot_change(): void
    {
        $this->salary($this->e);
        $this->at('2026-06-10 10:00');
        $this->applyLeave($this->e, '2026-06-11', '2026-06-11')->assertCreated();
        $this->approve()->assertOk();
        $this->at('2026-07-02 10:00');
        $this->lockedPayroll(6, 2026);
        $before = $this->used($this->e);

        $this->cancel()->assertUnprocessable();
        $this->applyLeave($this->e, '2026-06-30', '2026-07-01')->assertUnprocessable();
        $this->assertSame($before, $this->used($this->e));
        $this->assertSame('leave', $this->day($this->e, '2026-06-11')->status);
    }

    public function test_leave_approved_before_this_release_can_still_be_cancelled(): void
    {
        // Old behaviour: every calendar day charged to one year, no per-day rows.
        LeaveRequest::create(['employee_id' => $this->e->id, 'leave_type_id' => $this->leaveType()->id, 'from_date' => '2026-07-03', 'to_date' => '2026-07-06', 'days' => 4, 'status' => 'approved']);
        LeaveBalance::where('employee_id', $this->e->id)->update(['used_days' => 4]);
        foreach (['03', '04', '05', '06'] as $d) {
            AttendanceDaily::create(['employee_id' => $this->e->id, 'attendance_date' => "2026-07-{$d}", 'status' => 'leave', 'remarks' => 'Leave: Casual', 'punch_count' => 0]);
        }

        $this->cancel()->assertOk();
        $this->assertSame(0.0, $this->used($this->e));
        $this->assertSame(0, AttendanceDaily::count());
    }

    public function test_leave_needs_a_shift(): void
    {
        $this->e->update(['shift_id' => null]);
        $this->applyLeave($this->e, '2026-07-20', '2026-07-20')->assertUnprocessable()->assertJsonValidationErrors('from_date');
    }

    public function test_unpaid_leave_reduces_pay_and_paid_leave_does_not(): void
    {
        $this->salary($this->e, 31000);
        $this->present($this->e, '2026-07-01', '2026-07-31');
        AttendanceDaily::whereIn('attendance_date', ['2026-07-20', '2026-07-21'])->delete();
        $this->applyLeave($this->e, '2026-07-20', '2026-07-20')->assertCreated();
        $this->approve()->assertOk();
        $this->applyLeave($this->e, '2026-07-21', '2026-07-21', ['leave_type_id' => $this->leaveType(false)->id])->assertCreated();
        $this->approve()->assertOk();
        $this->at('2026-08-02 10:00');

        $pay = app(PayrollService::class)->buildPayslipData($this->e, 7, 2026);
        $this->assertEquals([1.0, 1.0, 1.0, 30000.0], [$pay['paid_leave_days'], $pay['unpaid_leave_days'], $pay['lop_days'], $pay['net_pay']]);
    }
}

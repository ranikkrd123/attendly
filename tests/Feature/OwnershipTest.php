<?php

namespace Tests\Feature;

use App\Models\EmployeeDocument;
use App\Models\LeaveRequest;
use App\Models\Payslip;
use Illuminate\Support\Facades\Storage;
use Tests\HrmsTestCase;

/** People only reach their own records, their team's, or what their role allows. */
class OwnershipTest extends HrmsTestCase
{
    private function document($employee, array $extra = []): EmployeeDocument
    {
        Storage::fake('local');
        Storage::disk('local')->put('employee-documents/test.pdf', 'private');

        return EmployeeDocument::create([
            'employee_id' => $employee->id, 'title' => 'Aadhaar', 'category' => 'aadhaar', 'original_name' => 'a.pdf',
            'stored_path' => 'employee-documents/test.pdf', 'mime_type' => 'application/pdf', 'file_size' => 7,
            'visible_to_employee' => true, ...$extra,
        ]);
    }

    public function test_payslips_are_private(): void
    {
        [$a, $b] = [$this->employee('A1'), $this->employee('B1')];
        $this->salary($b);
        $this->lockedPayroll(6, 2026);
        $slip = Payslip::where('employee_id', $b->id)->firstOrFail();

        foreach (["/api/payslips/{$slip->id}", "/api/payslips/{$slip->id}/pdf"] as $url) {
            $this->as($a->user)->getJson($url)->assertForbidden();
            $this->as($this->employee('M'.strlen($url), [], 'manager')->user)->getJson($url)->assertForbidden();
            $this->as($this->user('hr'))->getJson($url)->assertForbidden();
            $this->as($b->user)->getJson($url)->assertOk();
            $this->as($this->user('payroll_admin'))->getJson($url)->assertOk();
        }
    }

    public function test_draft_payslips_are_hidden_from_the_employee(): void
    {
        $e = $this->employee();
        $this->salary($e);
        app(\App\Services\PayrollService::class)->generateRun(6, 2026, null);

        $this->as($e->user)->getJson('/api/payslips/'.Payslip::first()->id)->assertForbidden();
        $this->as($e->user)->getJson('/api/payslips/my')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_documents_are_private(): void
    {
        Storage::fake('local');
        [$a, $b] = [$this->employee('A1'), $this->employee('B1')];
        $doc = $this->document($b);

        // 404, so the reply does not even confirm that the document exists.
        foreach (["/api/documents/{$doc->id}", "/api/documents/{$doc->id}/download"] as $url) {
            $this->as($a->user)->getJson($url)->assertNotFound();
            $this->as($this->user('payroll_admin'))->getJson($url)->assertNotFound();
            $this->as($b->user)->getJson($url)->assertOk();
            $this->as($this->user('hr'))->getJson($url)->assertOk();
        }

        $hidden = $this->document($b, ['visible_to_employee' => false]);
        $this->as($b->user)->getJson("/api/documents/{$hidden->id}/download")->assertNotFound();
    }

    public function test_the_directory_hides_private_fields(): void
    {
        [$a, $b] = [$this->employee('A1'), $this->employee('B1', ['phone' => '9876501234', 'whatsapp_phone' => '9876505678'])];

        foreach (['/api/directory', "/api/directory/{$b->id}", '/api/directory/org-chart', '/api/directory?search=9876501234'] as $url) {
            $body = $this->as($a->user)->getJson($url)->assertOk()->getContent();
            $this->assertStringNotContainsString('9876501234', $body, $url);
            $this->assertStringNotContainsString('9876505678', $body, $url);
            $this->assertStringNotContainsString('2025-01-01', $body, $url);
        }

        // Searching by a phone number must not confirm whose it is.
        $this->assertStringNotContainsString('B1', $this->as($a->user)->getJson('/api/directory?search=9876501234')->getContent());
        $this->assertStringContainsString('9876501234', $this->as($this->user('hr'))->getJson('/api/directory?search=9876501234')->getContent());
    }

    public function test_salary_and_documents_need_their_own_permission_on_the_employee_page(): void
    {
        $e = $this->employee();
        $this->salary($e, 43210);
        $this->document($e);

        $hr = $this->as($this->user('hr'))->getJson("/api/employees/{$e->id}")->assertOk()->assertJsonPath('data.salary_summary', null);
        $this->assertStringNotContainsString('43210', $hr->getContent());
        $payroll = $this->as($this->user('payroll_admin'))->getJson("/api/employees/{$e->id}")->assertOk();
        $this->assertEquals(43210, $payroll->json('data.salary_summary.gross'));
        $this->assertStringNotContainsString('Aadhaar', $payroll->getContent());
    }

    public function test_managers_only_reach_their_own_team(): void
    {
        $manager = $this->employee('MG', [], 'manager');
        $report = $this->employee('R1', ['manager_id' => $manager->id]);
        $below = $this->employee('R2', ['manager_id' => $report->id]);
        $other = $this->employee('OT');
        $this->present($report, '2026-07-01', '2026-07-01');
        $this->present($other, '2026-07-01', '2026-07-01');

        foreach ([$report, $below, $other] as $e) {
            $this->setBalance($e, 10);
            $this->applyLeave($e, '2026-07-20', '2026-07-20')->assertCreated();
        }

        foreach (['/api/attendance/sheet?month=7&year=2026', '/api/reports/attendance?month=7&year=2026'] as $url) {
            $body = $this->as($manager->user)->getJson($url)->assertOk()->getContent();
            $this->assertStringContainsString('"R1"', $body, $url);
            $this->assertStringContainsString('"R2"', $body, $url);
            $this->assertStringNotContainsString('"OT"', $body, $url);
        }

        $this->as($manager->user)->getJson('/api/attendance/daily/'.$this->day($report, '2026-07-01')->id)->assertOk();
        $this->as($manager->user)->getJson('/api/attendance/daily/'.$this->day($other, '2026-07-01')->id)->assertForbidden();

        $this->as($manager->user)->getJson('/api/reports/leave?year=2026')->assertOk()->assertJsonPath('summary.total_requests', 2);
        $this->as($manager->user)->getJson('/api/leave/requests')->assertOk()->assertJsonCount(2, 'data');
        $approve = fn ($e) => $this->as($manager->user)->putJson("/api/leave/requests/{$this->lastLeave($e)->id}/approve");
        $approve($below)->assertOk();
        $approve($other)->assertForbidden();
        $this->as($manager->user)->putJson("/api/leave/requests/{$this->lastLeave($other)->id}/reject")->assertForbidden();
        $this->as($manager->user)->postJson("/api/leave/requests/{$this->lastLeave($other)->id}/cancel")->assertForbidden();
        $this->assertSame('pending', $this->lastLeave($other)->status);
    }

    public function test_nobody_approves_their_own_leave(): void
    {
        foreach (['hr' => 'H1', 'manager' => 'M1'] as $role => $code) {
            $e = $this->employee($code, [], $role);
            $this->setBalance($e, 10);
            $this->applyLeave($e, '2026-07-20', '2026-07-20')->assertCreated();
            $this->as($e->user)->putJson("/api/leave/requests/{$this->lastLeave($e)->id}/approve")->assertForbidden();
        }

        $this->assertSame(0, LeaveRequest::where('status', 'approved')->count());
    }

    public function test_notifications_and_saved_reports_are_private(): void
    {
        [$a, $b] = [$this->employee('A1', [], 'manager'), $this->employee('B1', [], 'manager')];
        $note = $b->user->appNotifications()->create(['title' => 'x', 'type' => 'info']);
        $this->as($a->user)->postJson("/api/notifications/{$note->id}/read")->assertStatus(403);

        $id = $this->as($b->user)->postJson('/api/reports/saved', ['name' => 'n', 'report_type' => 'leave', 'filters' => ['year' => 2026]])->assertCreated()->json('data.id');
        $this->as($a->user)->deleteJson("/api/reports/saved/{$id}")->assertForbidden();
    }
}

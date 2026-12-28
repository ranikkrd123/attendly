<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Payslip</title>
    <style>
        * { font-family: DejaVu Sans, sans-serif; }
        body { font-size: 12px; color: #222; margin: 0; padding: 24px; }
        .header { text-align: center; border-bottom: 2px solid #0d6efd; padding-bottom: 10px; margin-bottom: 16px; }
        .header h1 { margin: 0; font-size: 20px; color: #0d6efd; }
        .header p { margin: 2px 0 0; font-size: 13px; color: #555; }
        table { width: 100%; border-collapse: collapse; }
        .meta td { padding: 3px 6px; vertical-align: top; }
        .meta .label { color: #666; width: 120px; }
        .section-title { background: #f1f3f5; padding: 6px 8px; font-weight: bold; margin-top: 14px; border-left: 3px solid #0d6efd; }
        .lines { margin-top: 6px; }
        .lines th { text-align: left; background: #fafafa; padding: 6px 8px; border-bottom: 1px solid #dee2e6; }
        .lines td { padding: 5px 8px; border-bottom: 1px solid #f1f1f1; }
        .amount { text-align: right; }
        .totals td { padding: 6px 8px; font-weight: bold; border-top: 2px solid #dee2e6; }
        .net { margin-top: 16px; background: #e7f1ff; padding: 10px 12px; border-radius: 4px; }
        .net .big { font-size: 18px; font-weight: bold; color: #084298; }
        .attendance { margin-top: 14px; font-size: 11px; }
        .attendance td { padding: 4px 8px; border: 1px solid #eee; }
        .footer { margin-top: 24px; text-align: center; color: #999; font-size: 10px; }
        .badge { display: inline-block; padding: 2px 8px; border-radius: 10px; font-size: 10px; }
        .badge-locked { background: #d1e7dd; color: #0f5132; }
        .badge-draft { background: #fff3cd; color: #664d03; }
    </style>
</head>
<body>
@php
    $rupees = fn ($n) => 'INR ' . number_format((float) $n, 2);
@endphp

<div class="header">
    <h1>{{ $company }}</h1>
    <p>Payslip for {{ $monthLabel }}</p>
</div>

@if ($payslip->payrollRun?->isDemo())
    <p style="border: 2px solid #b02a37; color: #b02a37; padding: 8px; text-align: center; font-weight: bold;">DEMONSTRATION DATA: NOT A REAL PAYSLIP</p>
@elseif ($payslip->payrollRun?->isFrozen())
    <p style="border: 2px solid #997404; color: #664d03; padding: 8px; text-align: center; font-weight: bold;">UNVERIFIED: NOT CONFIRMED FOR PAYMENT</p>
@endif

<table class="meta">
    <tr>
        <td class="label">Employee</td>
        <td>{{ trim($payslip->employee->first_name . ' ' . ($payslip->employee->last_name ?? '')) }}</td>
        <td class="label">Employee Code</td>
        <td>{{ $payslip->employee->employee_code }}</td>
    </tr>
    <tr>
        <td class="label">Department</td>
        <td>{{ $payslip->employee->department->name ?? '-' }}</td>
        <td class="label">Designation</td>
        <td>{{ $payslip->employee->designation->name ?? '-' }}</td>
    </tr>
    <tr>
        <td class="label">Pay Period</td>
        <td>{{ $monthLabel }}</td>
        <td class="label">Status</td>
        <td>
            <span class="badge {{ $payslip->payrollRun->status === 'locked' ? 'badge-locked' : 'badge-draft' }}">
                {{ ucfirst($payslip->payrollRun->status) }}
            </span>
        </td>
    </tr>
</table>

<div class="section-title">Earnings</div>
<table class="lines">
    <thead>
        <tr><th>Component</th><th class="amount">Amount</th></tr>
    </thead>
    <tbody>
        @foreach ($payslip->earnings ?? [] as $line)
            <tr>
                <td>{{ $line['name'] }}@if (($line['type'] ?? '') === 'bonus') <em style="color:#0d6efd;">(bonus)</em>@endif</td>
                <td class="amount">{{ $rupees($line['amount']) }}</td>
            </tr>
        @endforeach
        <tr class="totals"><td>Gross Earnings</td><td class="amount">{{ $rupees($payslip->gross_earnings) }}</td></tr>
    </tbody>
</table>

<div class="section-title">Deductions</div>
<table class="lines">
    <thead>
        <tr><th>Component</th><th class="amount">Amount</th></tr>
    </thead>
    <tbody>
        @foreach ($payslip->deductions ?? [] as $line)
            <tr>
                <td>{{ $line['name'] }}@if (($line['type'] ?? '') === 'statutory') <em style="color:#666;">(statutory)</em>@elseif (($line['type'] ?? '') === 'other') <em style="color:#996600;">(one-off)</em>@endif</td>
                <td class="amount">{{ $rupees($line['amount']) }}</td>
            </tr>
        @endforeach
        @if ($payslip->lop_amount > 0)
            <tr><td>Loss of Pay ({{ rtrim(rtrim((string) $payslip->lop_days, '0'), '.') }} day/s)</td><td class="amount">{{ $rupees($payslip->lop_amount) }}</td></tr>
        @endif
        @if ($payslip->not_employed_amount > 0)
            <tr><td>Days before joining / after exit ({{ rtrim(rtrim((string) $payslip->not_employed_days, '0'), '.') }} day/s)</td><td class="amount">{{ $rupees($payslip->not_employed_amount) }}</td></tr>
        @endif
        <tr class="totals"><td>Total Deductions</td><td class="amount">{{ $rupees($payslip->fixed_deductions + $payslip->lop_amount + $payslip->not_employed_amount) }}</td></tr>
    </tbody>
</table>

<div class="net">
    <table>
        <tr>
            <td>Net Pay</td>
            <td class="amount big">{{ $rupees($payslip->net_pay) }}</td>
        </tr>
    </table>
</div>

<div class="section-title">Attendance Summary</div>
<table class="attendance">
    <tr>
        <td>Days in month: <strong>{{ $payslip->days_in_month }}</strong></td>
        <td>Payable days: <strong>{{ rtrim(rtrim((string) $payslip->payable_days, '0'), '.') }}</strong></td>
        <td>Present: <strong>{{ rtrim(rtrim((string) $payslip->present_days, '0'), '.') }}</strong></td>
        <td>Paid leave: <strong>{{ rtrim(rtrim((string) $payslip->paid_leave_days, '0'), '.') }}</strong></td>
    </tr>
    <tr>
        <td>Unpaid leave: <strong>{{ rtrim(rtrim((string) $payslip->unpaid_leave_days, '0'), '.') }}</strong></td>
        <td>Absent: <strong>{{ rtrim(rtrim((string) $payslip->absent_days, '0'), '.') }}</strong></td>
        <td>Weekly off: <strong>{{ $payslip->weekly_off_days }}</strong></td>
        <td>Holidays: <strong>{{ $payslip->holiday_days }}</strong></td>
    </tr>
</table>

<div class="footer">
    This is a computer-generated payslip and does not require a signature. Generated on {{ \App\Support\BusinessTime::now()->format('d M Y, H:i') }}.
</div>
</body>
</html>

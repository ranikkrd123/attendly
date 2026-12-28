<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Payroll Report</title>
    @include('reports._styles')
</head>
<body>
<div class="header">
    <h1>{{ $company }}</h1>
    <p>Payroll Report — {{ $periodLabel }}</p>
</div>

<div class="meta">Generated on {{ $generatedAt }} · Status: {{ ucfirst($status) }}</div>

<table class="summary">
    <tr>
        <td><div class="label">Headcount</div><div class="value">{{ $summary['headcount'] }}</div></td>
        <td><div class="label">Total Gross</div><div class="value">{{ $rupees($summary['total_gross']) }}</div></td>
        <td><div class="label">Total Deductions</div><div class="value">{{ $rupees($summary['total_deductions']) }}</div></td>
        <td><div class="label">Total Net Pay</div><div class="value">{{ $rupees($summary['total_net']) }}</div></td>
    </tr>
</table>

@if(count($byDepartment) > 0)
<div class="section-title">Cost by Department</div>
<table class="data">
    <thead>
        <tr><th>Department</th><th class="text-end">Headcount</th><th class="text-end">Gross</th><th class="text-end">Net</th></tr>
    </thead>
    <tbody>
        @foreach($byDepartment as $d)
        <tr>
            <td>{{ $d['department'] }}</td>
            <td class="text-end">{{ $d['headcount'] }}</td>
            <td class="text-end">{{ $rupees($d['gross']) }}</td>
            <td class="text-end">{{ $rupees($d['net']) }}</td>
        </tr>
        @endforeach
    </tbody>
</table>
@endif

<div class="section-title">Per-Employee Payroll</div>
<table class="data">
    <thead>
        <tr>
            <th>Code</th><th>Name</th><th>Department</th>
            <th class="text-end">Gross</th><th class="text-end">LOP</th>
            <th class="text-end">Not Employed</th>
            <th class="text-end">Deductions</th><th class="text-end">Net Pay</th>
        </tr>
    </thead>
    <tbody>
        @foreach($rows as $r)
        <tr>
            <td>{{ $r['employee_code'] }}</td>
            <td>{{ $r['name'] }}</td>
            <td>{{ $r['department'] }}</td>
            <td class="text-end">{{ $rupees($r['gross']) }}</td>
            <td class="text-end">{{ $r['lop'] > 0 ? $rupees($r['lop']) : '—' }}</td>
            <td class="text-end">{{ $r['not_employed'] > 0 ? $rupees($r['not_employed']) : '—' }}</td>
            <td class="text-end">{{ $rupees($r['deductions']) }}</td>
            <td class="text-end">{{ $rupees($r['net']) }}</td>
        </tr>
        @endforeach
    </tbody>
</table>

<div class="footer">Confidential — {{ $company }} HRMS</div>
</body>
</html>

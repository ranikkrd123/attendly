<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Leave Report</title>
    @include('reports._styles')
</head>
<body>
<div class="header">
    <h1>{{ $company }}</h1>
    <p>Leave Report — {{ $year }}</p>
</div>

<div class="meta">Generated on {{ $generatedAt }}@if($departmentLabel) · {{ $departmentLabel }}@endif</div>

<table class="summary">
    <tr>
        <td><div class="label">Total Requests</div><div class="value">{{ $summary['total_requests'] }}</div></td>
        <td><div class="label">Approved</div><div class="value">{{ $summary['approved'] }}</div></td>
        <td><div class="label">Pending</div><div class="value">{{ $summary['pending'] }}</div></td>
        <td><div class="label">Rejected</div><div class="value">{{ $summary['rejected'] }}</div></td>
        <td><div class="label">Approved Days</div><div class="value">{{ $summary['total_days'] }}</div></td>
    </tr>
</table>

@if(count($byType) > 0)
<div class="section-title">Leave Days by Type</div>
<table class="data">
    <thead><tr><th>Leave Type</th><th class="text-end">Days</th></tr></thead>
    <tbody>
        @foreach($byType as $t)
        <tr><td>{{ $t['type'] }}</td><td class="text-end">{{ $t['days'] }}</td></tr>
        @endforeach
    </tbody>
</table>
@endif

<div class="section-title">Leave by Employee (Approved)</div>
<table class="data">
    <thead>
        <tr><th>Code</th><th>Employee</th><th class="text-end">Days</th><th class="text-end">Requests</th></tr>
    </thead>
    <tbody>
        @forelse($rows as $r)
        <tr>
            <td>{{ $r['employee_code'] }}</td>
            <td>{{ $r['name'] }}</td>
            <td class="text-end">{{ $r['days'] }}</td>
            <td class="text-end">{{ $r['requests'] }}</td>
        </tr>
        @empty
        <tr><td colspan="4">No approved leave for this period.</td></tr>
        @endforelse
    </tbody>
</table>

<div class="footer">Confidential — {{ $company }} HRMS</div>
</body>
</html>

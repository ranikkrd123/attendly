<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Attendance Report</title>
    @include('reports._styles')
</head>
<body>
<div class="header">
    <h1>{{ $company }}</h1>
    <p>Attendance Report — {{ $periodLabel }}</p>
</div>

<div class="meta">Generated on {{ $generatedAt }}@if($departmentLabel) · {{ $departmentLabel }}@endif</div>

@if ($demoDays > 0)
    <div class="meta"><strong>{{ $demoDays }} demonstration attendance day(s) are left out. They show as absent unless real attendance exists.</strong></div>
@endif

<table class="summary">
    <tr>
        <td><div class="label">Employees</div><div class="value">{{ $summary['employees'] }}</div></td>
        <td><div class="label">Present Days</div><div class="value">{{ $summary['total_present'] }}</div></td>
        <td><div class="label">Absent Days</div><div class="value">{{ $summary['total_absent'] }}</div></td>
        <td><div class="label">Leave Days</div><div class="value">{{ $summary['total_leave'] }}</div></td>
        <td><div class="label">Avg Attendance</div><div class="value">{{ $summary['avg_attendance_pct'] }}%</div></td>
    </tr>
</table>

<div class="section-title">Per-Employee Summary</div>
<table class="data">
    <thead>
        <tr>
            <th>Code</th><th>Name</th><th>Department</th>
            <th class="text-end">Present</th><th class="text-end">Absent</th>
            <th class="text-end">Leave</th><th class="text-end">Late</th><th class="text-end">Weekly Off</th>
        </tr>
    </thead>
    <tbody>
        @foreach($rows as $r)
        <tr>
            <td>{{ $r['employee_code'] }}</td>
            <td>{{ $r['name'] }}</td>
            <td>{{ $r['department'] ?? '—' }}</td>
            <td class="text-end">{{ $r['present'] }}</td>
            <td class="text-end">{{ $r['absent'] }}</td>
            <td class="text-end">{{ $r['leave'] }}</td>
            <td class="text-end">{{ $r['late'] }}</td>
            <td class="text-end">{{ $r['weekly_off'] }}</td>
        </tr>
        @endforeach
    </tbody>
</table>

<div class="footer">Confidential — {{ $company }} HRMS</div>
</body>
</html>

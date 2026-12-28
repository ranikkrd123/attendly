<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Profile completed</title>
</head>
<body style="font-family: Arial, sans-serif; line-height: 1.5; color: #222;">
    <h2 style="margin-bottom: 0.5rem;">Employee profile completed</h2>
    <p style="margin-top: 0;">
        <strong>{{ $employee->full_name }}</strong> ({{ $employee->employee_code }}) has completed their onboarding profile at 100%.
    </p>

    <table cellpadding="6" cellspacing="0" style="border-collapse: collapse; margin: 1rem 0;">
        <tr>
            <td style="color: #666;">Department</td>
            <td>{{ $profile['employee']['department'] ?? '—' }}</td>
        </tr>
        <tr>
            <td style="color: #666;">Designation</td>
            <td>{{ $profile['employee']['designation'] ?? '—' }}</td>
        </tr>
        <tr>
            <td style="color: #666;">Joining date</td>
            <td>{{ $profile['employee']['joining_date'] ?? '—' }}</td>
        </tr>
        <tr>
            <td style="color: #666;">Work email</td>
            <td>{{ $profile['contact']['email'] ?? $employee->email }}</td>
        </tr>
        <tr>
            <td style="color: #666;">Phone</td>
            <td>{{ $profile['contact']['phone'] ?? '—' }}</td>
        </tr>
        <tr>
            <td style="color: #666;">WhatsApp</td>
            <td>{{ $profile['contact']['whatsapp_phone'] ?? '—' }}</td>
        </tr>
        <tr>
            <td style="color: #666;">Completed at</td>
            <td>{{ $profile['profile_completed_at'] ? \App\Support\BusinessTime::local(\Carbon\Carbon::parse($profile['profile_completed_at']))->format('d M Y, h:i A') : \App\Support\BusinessTime::now()->format('d M Y, h:i A') }}</td>
        </tr>
    </table>

    <p style="color: #666; font-size: 14px;">
        All required contact details and legal documents are on file. You can review the employee record in the HR portal.
    </p>
</body>
</html>

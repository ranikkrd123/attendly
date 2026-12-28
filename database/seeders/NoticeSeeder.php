<?php

namespace Database\Seeders;

use App\Models\Notice;
use App\Models\User;
use Illuminate\Database\Seeder;

class NoticeSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::where('role', 'admin')->first();

        if (! $admin || Notice::exists()) {
            return;
        }

        $policies = [
            [
                'type' => 'policy',
                'title' => 'Leave & Attendance Policy',
                'body' => "All employees must mark attendance through the biometric system or approved WFH process.\n\nLeave applications should be submitted at least 3 days in advance for planned leave. Emergency leave must be intimated to the reporting manager on the same day.\n\nUnapproved absence may result in loss of pay as per company rules.",
                'category' => 'leave',
                'status' => 'published',
                'is_pinned' => true,
                'effective_date' => now()->subMonths(6)->toDateString(),
                'published_at' => now()->subMonths(6),
            ],
            [
                'type' => 'policy',
                'title' => 'IT Acceptable Use Policy',
                'body' => "Company laptops, email, and network resources are for business use. Do not install unauthorized software or share login credentials.\n\nReport security incidents to IT immediately. All data must be stored on approved cloud drives only.",
                'category' => 'it',
                'status' => 'published',
                'is_pinned' => false,
                'effective_date' => now()->subMonths(3)->toDateString(),
                'published_at' => now()->subMonths(3),
            ],
            [
                'type' => 'policy',
                'title' => 'Workplace Code of Conduct',
                'body' => "We are committed to a respectful, inclusive workplace. Harassment, discrimination, and retaliation are strictly prohibited.\n\nEmployees must disclose conflicts of interest and follow the grievance redressal process outlined in the employee handbook.",
                'category' => 'conduct',
                'status' => 'published',
                'is_pinned' => false,
                'effective_date' => now()->subMonths(12)->toDateString(),
                'published_at' => now()->subMonths(12),
            ],
        ];

        $events = [
            [
                'type' => 'event',
                'title' => 'Town Hall — Q2 Review',
                'body' => "Join leadership for a company-wide town hall covering Q2 results, product roadmap, and open Q&A.\n\nAll employees are encouraged to attend. Questions can be submitted in advance to HR.",
                'status' => 'published',
                'event_date' => now()->addDays(10)->toDateString(),
                'location' => 'Main Auditorium, 4th Floor',
                'published_at' => now()->subDays(2),
            ],
            [
                'type' => 'event',
                'title' => 'Team Building Outing',
                'body' => 'Annual team outing to Lonavala. Buses will depart from the office at 7:00 AM. Carry your ID and comfortable clothing.',
                'status' => 'published',
                'event_date' => now()->addDays(24)->toDateString(),
                'event_end_date' => now()->addDays(25)->toDateString(),
                'location' => 'Lonavala Resort',
                'published_at' => now()->subDay(),
            ],
            [
                'type' => 'event',
                'title' => 'Independence Day Celebration',
                'body' => 'Flag hoisting at 9:00 AM followed by cultural programs and snacks in the cafeteria.',
                'status' => 'published',
                'event_date' => now()->addMonths(1)->startOfMonth()->addDays(14)->toDateString(),
                'location' => 'Office Premises',
                'published_at' => now(),
            ],
        ];

        foreach ([...$policies, ...$events] as $notice) {
            Notice::create([...$notice, 'created_by' => $admin->id]);
        }
    }
}

<?php

namespace Database\Seeders;

use App\Models\Announcement;
use App\Models\User;
use Illuminate\Database\Seeder;

class AnnouncementSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::where('role', 'admin')->first();

        if (! $admin) {
            return;
        }

        if (Announcement::exists()) {
            return;
        }

        $posts = [
            [
                'title' => 'Welcome to Personal HRMS',
                'body' => "We're excited to launch our new HR portal. Use this platform to view attendance, apply for leave, download payslips, and stay updated with company announcements.\n\nIf you need help getting started, contact the HR team.",
                'priority' => 'important',
                'status' => 'published',
                'published_at' => now()->subDays(3),
            ],
            [
                'title' => 'Office Timings — Summer Schedule',
                'body' => 'Effective from next Monday, office hours will be 9:30 AM to 6:30 PM until further notice. Please plan your commute accordingly.',
                'priority' => 'normal',
                'status' => 'published',
                'published_at' => now()->subDay(),
            ],
            [
                'title' => 'Annual Health Check-up Camp',
                'body' => 'HR is organizing a health check-up camp on the 15th of this month in the cafeteria from 10 AM to 4 PM. Registration details will follow.',
                'priority' => 'urgent',
                'status' => 'published',
                'published_at' => now(),
                'expires_at' => now()->addDays(30)->toDateString(),
            ],
        ];

        foreach ($posts as $post) {
            Announcement::create([
                ...$post,
                'created_by' => $admin->id,
            ]);
        }
    }
}

<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

class DocumentSeeder extends Seeder
{
    public function run(): void
    {
        if (EmployeeDocument::exists()) {
            return;
        }

        $admin = User::where('role', 'admin')->first();
        $employees = Employee::where('status', 'active')->orderBy('id')->take(3)->get();

        if (! $admin || $employees->isEmpty()) {
            return;
        }

        $samples = [
            ['title' => 'Offer Letter', 'category' => 'offer_letter', 'filename' => 'offer-letter.pdf'],
            ['title' => 'Aadhaar Card', 'category' => 'id_proof', 'filename' => 'aadhaar.pdf', 'expiry' => now()->addYears(2)],
            ['title' => 'Resume', 'category' => 'resume', 'filename' => 'resume.pdf'],
        ];

        foreach ($employees as $i => $employee) {
            $sample = $samples[$i % count($samples)];
            $content = "%PDF-1.4\n% Demo document for {$employee->full_name}\n";
            $storedPath = Storage::disk('local')->put('employee-documents/demo-'.$employee->id.'-'.$sample['filename'], $content);

            EmployeeDocument::create([
                'employee_id' => $employee->id,
                'title' => $sample['title'],
                'category' => $sample['category'],
                'description' => 'Demo document seeded for local testing.',
                'original_name' => $sample['filename'],
                'stored_path' => $storedPath,
                'mime_type' => 'application/pdf',
                'size' => strlen($content),
                'expiry_date' => isset($sample['expiry']) ? $sample['expiry']->toDateString() : null,
                'visible_to_employee' => true,
                'uploaded_by' => $admin->id,
            ]);
        }
    }
}

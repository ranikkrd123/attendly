<?php

return [
    /** Document categories the employee must upload (one file each). */
    'document_slots' => [
        'aadhaar_front' => 'Aadhaar Card (Front)',
        'aadhaar_back' => 'Aadhaar Card (Back)',
        'pan_front' => 'PAN Card (Front)',
        'pan_back' => 'PAN Card (Back)',
        'qualification' => 'Qualification Certificate',
        'profile_photo' => 'Profile Picture',
    ],

    /** Contact fields counted toward completion. Email is HR-managed (read-only for employee). */
    'contact_fields' => [
        'email' => ['label' => 'Work email (from HR)', 'hr_managed' => true],
        'phone' => ['label' => 'Phone number', 'hr_managed' => false],
        'whatsapp_phone' => ['label' => 'WhatsApp number', 'hr_managed' => false],
    ],

    /** Block leave applications until profile reaches 100%. */
    'block_leave_until_complete' => env('PROFILE_BLOCK_LEAVE', true),

    /** Comma-separated HR inbox(es) notified when a joinee completes onboarding. */
    'hr_notification_email' => env('HR_NOTIFICATION_EMAIL'),
];

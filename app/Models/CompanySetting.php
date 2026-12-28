<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CompanySetting extends Model
{
    protected $fillable = [
        'company_name',
        'legal_name',
        'registration_number',
        'address',
        'city',
        'state',
        'pincode',
        'phone',
        'email',
        'website',
        'timezone',
        'currency',
        'currency_symbol',
        'date_format',
        'working_days',
        'smtp_host',
        'smtp_port',
        'smtp_username',
        'smtp_password',
        'smtp_encryption',
        'mail_from_address',
        'mail_from_name',
        'app_display_name',
        'primary_color',
        'logo_url',
    ];

    protected function casts(): array
    {
        return [
            'working_days' => 'array',
            'smtp_port' => 'integer',
            'smtp_password' => 'encrypted',
        ];
    }

    public static function current(): self
    {
        return static::query()->firstOrCreate([], [
            'company_name' => config('app.name', 'Personal HRMS'),
            'app_display_name' => config('app.name', 'Personal HRMS'),
            'timezone' => 'Asia/Kolkata',
            'currency' => 'INR',
            'currency_symbol' => '₹',
            'date_format' => 'd-m-Y',
            'working_days' => ['mon', 'tue', 'wed', 'thu', 'fri'],
            'primary_color' => '#2563eb',
        ]);
    }

    /** Company name used on payslips, reports, and UI header. */
    public function displayName(): string
    {
        return $this->app_display_name ?: $this->company_name ?: config('app.name');
    }

    /**
     * @return array<string, mixed>
     */
    public function toApiArray(bool $includeSecrets = false): array
    {
        $data = $this->toArray();
        unset($data['smtp_password']);
        $data['has_smtp_password'] = ! empty($this->smtp_password);

        return $data;
    }
}

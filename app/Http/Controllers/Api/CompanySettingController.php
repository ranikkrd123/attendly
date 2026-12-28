<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CompanySetting;
use App\Services\AuditService;
use App\Support\BusinessTime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CompanySettingController extends Controller
{
    private const WORKING_DAY_KEYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

    public function __construct(private readonly AuditService $audit) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => CompanySetting::current()->toApiArray()]);
    }

    /** Lightweight branding info for all authenticated users. */
    public function branding(): JsonResponse
    {
        $s = CompanySetting::current();

        return response()->json([
            'data' => [
                'company_name' => $s->company_name,
                'app_display_name' => $s->displayName(),
                'primary_color' => $s->primary_color,
                'logo_url' => $s->logo_url,
                'currency' => $s->currency,
                'currency_symbol' => $s->currency_symbol,
                'support_email' => $s->email,
                'support_phone' => $s->phone,
            ],
        ]);
    }

    public function options(): JsonResponse
    {
        return response()->json([
            // Fixed by APP_TIMEZONE. Changing it would move the dates of past attendance.
            'timezones' => [BusinessTime::timezone()],
            'currencies' => [
                ['code' => 'INR', 'symbol' => '₹', 'label' => 'Indian Rupee (INR)'],
                ['code' => 'USD', 'symbol' => '$', 'label' => 'US Dollar (USD)'],
                ['code' => 'EUR', 'symbol' => '€', 'label' => 'Euro (EUR)'],
                ['code' => 'GBP', 'symbol' => '£', 'label' => 'British Pound (GBP)'],
                ['code' => 'AED', 'symbol' => 'د.إ', 'label' => 'UAE Dirham (AED)'],
            ],
            'date_formats' => [
                ['value' => 'd-m-Y', 'label' => 'DD-MM-YYYY (31-12-2026)'],
                ['value' => 'm/d/Y', 'label' => 'MM/DD/YYYY (12/31/2026)'],
                ['value' => 'Y-m-d', 'label' => 'YYYY-MM-DD (2026-12-31)'],
                ['value' => 'd M Y', 'label' => 'DD Mon YYYY (31 Dec 2026)'],
            ],
            'working_day_keys' => self::WORKING_DAY_KEYS,
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'company_name' => ['sometimes', 'required', 'string', 'max:255'],
            'legal_name' => ['nullable', 'string', 'max:255'],
            'registration_number' => ['nullable', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:1000'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'pincode' => ['nullable', 'string', 'max:10'],
            'phone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
            'website' => ['nullable', 'string', 'max:255'],
            'timezone' => ['sometimes', 'required', 'string', Rule::in([BusinessTime::timezone()])],
            'currency' => ['sometimes', 'required', 'string', 'size:3'],
            'currency_symbol' => ['sometimes', 'required', 'string', 'max:5'],
            'date_format' => ['sometimes', 'required', 'string', 'max:20'],
            'working_days' => ['sometimes', 'required', 'array', 'min:1'],
            'working_days.*' => ['string', Rule::in(self::WORKING_DAY_KEYS)],
            'smtp_host' => ['nullable', 'string', 'max:255'],
            'smtp_port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'smtp_username' => ['nullable', 'string', 'max:255'],
            'smtp_password' => ['nullable', 'string', 'max:500'],
            'smtp_encryption' => ['nullable', 'string', Rule::in(['tls', 'ssl', ''])],
            'mail_from_address' => ['nullable', 'email', 'max:255'],
            'mail_from_name' => ['nullable', 'string', 'max:255'],
            'app_display_name' => ['sometimes', 'required', 'string', 'max:255'],
            'primary_color' => ['sometimes', 'required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'logo_url' => ['nullable', 'string', 'max:500'],
        ]);

        $settings = CompanySetting::current();

        // Leave password unchanged when blank on update.
        if (array_key_exists('smtp_password', $validated) && $validated['smtp_password'] === '') {
            unset($validated['smtp_password']);
        }

        if (array_key_exists('smtp_encryption', $validated) && $validated['smtp_encryption'] === '') {
            $validated['smtp_encryption'] = null;
        }

        $before = $settings->attributesToArray();
        $settings->update($validated);
        $this->audit->logChanges('settings.updated', $settings, $before);

        return response()->json([
            'message' => 'Settings saved successfully.',
            'data' => $settings->fresh()->toApiArray(),
        ]);
    }
}

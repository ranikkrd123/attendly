<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PayrollSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PayrollSettingController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json(['data' => PayrollSetting::current()]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'pf_enabled' => ['required', 'boolean'],
            'pf_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'pf_wage_ceiling' => ['required', 'numeric', 'min:0'],
            'esi_enabled' => ['required', 'boolean'],
            'esi_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'esi_gross_ceiling' => ['required', 'numeric', 'min:0'],
            'pt_enabled' => ['required', 'boolean'],
            'pt_amount' => ['required', 'numeric', 'min:0'],
            'pt_gross_threshold' => ['required', 'numeric', 'min:0'],
        ]);

        $settings = PayrollSetting::current();
        $settings->update($validated);

        return response()->json([
            'message' => 'Statutory settings updated.',
            'data' => $settings->fresh(),
        ]);
    }
}

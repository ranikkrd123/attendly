<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Shift;
use Illuminate\Http\JsonResponse;

class ShiftController extends Controller
{
    public function index(): JsonResponse
    {
        $shifts = Shift::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        return response()->json(['data' => $shifts]);
    }
}

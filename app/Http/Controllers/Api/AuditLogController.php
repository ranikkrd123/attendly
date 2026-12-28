<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Support\BusinessTime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $v = $request->validate([
            'action' => ['nullable', 'string', 'max:80'],
            'employee_id' => ['nullable', 'integer'],
            'actor_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $tz = BusinessTime::timezone();

        $page = AuditLog::query()
            ->when($v['action'] ?? null, fn ($q, $a) => $q->where('action', 'like', addcslashes($a, '%_\\').'%'))
            ->when($v['employee_id'] ?? null, fn ($q, $id) => $q->where('employee_id', $id))
            ->when($v['actor_id'] ?? null, fn ($q, $id) => $q->where('actor_id', $id))
            ->when($v['from'] ?? null, fn ($q, $d) => $q->where('created_at', '>=', \Carbon\Carbon::parse($d, $tz)->startOfDay()->utc()))
            ->when($v['to'] ?? null, fn ($q, $d) => $q->where('created_at', '<=', \Carbon\Carbon::parse($d, $tz)->endOfDay()->utc()))
            ->orderByDesc('id')
            ->paginate((int) ($v['per_page'] ?? 25));

        return response()->json($page);
    }
}

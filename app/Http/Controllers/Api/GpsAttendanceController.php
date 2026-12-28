<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AttendanceEvent;
use App\Models\AttendancePunch;
use App\Models\AttendanceSession;
use App\Models\Employee;
use App\Services\GpsAttendanceService;
use App\Support\BusinessTime;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class GpsAttendanceController extends Controller
{
    public function __construct(private readonly GpsAttendanceService $gps) {}

    /** The signed-in employee's own punches for today. */
    public function status(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->state($this->employee($request))]);
    }

    public function punchIn(Request $request): JsonResponse
    {
        return $this->punch($request, AttendanceEvent::IN, $this->locationRules());
    }

    public function punchOut(Request $request): JsonResponse
    {
        return $this->punch($request, AttendanceEvent::OUT, $this->locationRules());
    }

    /** The phone gave no location. The time is kept, but counts only if HR accepts it. */
    public function withoutLocation(Request $request): JsonResponse
    {
        $request->validate(['type' => ['required', Rule::in([AttendanceEvent::IN, AttendanceEvent::OUT])]]);

        return $this->punch($request, $request->input('type'), [
            'location_problem' => ['required', Rule::in(AttendanceEvent::PROBLEMS)],
            'note' => ['required', 'string', 'min:5', 'max:500'],
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'employee_id' => ['nullable', 'integer'],
            'attention' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $page = AttendanceSession::with(['events', 'employee:id,user_id,employee_code,first_name,last_name', 'reviewer:id,name'])
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->where('work_date', '>=', $from))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->where('work_date', '<=', $to))
            ->when($filters['employee_id'] ?? null, fn ($q, $id) => $q->where('employee_id', $id))
            ->when($request->boolean('attention'), fn ($q) => $q->needsAttention())
            ->orderByDesc('work_date')->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 25));

        $sessions = $page->getCollection();
        $machine = AttendancePunch::notFromPhone()->counted()
            ->whereIn('employee_id', $sessions->pluck('employee_id')->unique())
            ->where(fn ($q) => $sessions->pluck('work_date')->unique()
                ->each(fn ($date) => $q->orWhereDate('punch_datetime', $date)))
            ->orderBy('punch_datetime')->get(['employee_id', 'punch_datetime'])
            ->groupBy(fn ($p) => $p->employee_id.$p->punch_datetime->format('Y-m-d'));

        $page->setCollection($sessions->map(fn (AttendanceSession $s) => $this->forReview(
            $s, $request, $machine->get($s->employee_id.$s->work_date->format('Y-m-d')) ?? collect(),
        )));

        return response()->json($page->toArray() + ['needs_attention' => AttendanceSession::needsAttention()->count()]);
    }

    public function review(Request $request, AttendanceSession $session): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected', 'partial'])],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $session = $this->gps->review($session, $request->user(), $data['decision'], $data['reason']);

        return response()->json(['message' => 'Your decision was saved.', 'data' => $session->summary()]);
    }

    private function locationRules(): array
    {
        return [
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            // In meters. A location without it cannot be judged, so it is refused.
            'accuracy' => ['required', 'numeric', 'gt:0', 'max:20000000'],
        ];
    }

    /** Only the fields named in the rules are used: an employee ID or a time in the request changes nothing. */
    private function punch(Request $request, string $type, array $rules): JsonResponse
    {
        $data = $request->validate($rules + [
            'captured_at' => ['required', 'date'],
            'idempotency_key' => ['required', 'uuid'],
            'device' => ['nullable', 'string', 'max:100'],
        ]);

        $employee = $this->employee($request);
        $result = $this->gps->punch($employee, $request->user(), $type, $data, $request->ip(), $request->userAgent());

        return response()->json([
            'message' => match (true) {
                isset($data['location_problem']) => 'Sent to HR. It counts once they accept it.',
                $type === AttendanceEvent::IN => 'You are punched in.',
                in_array('too_long', $result['session']->flags ?? [], true) => 'Punch Out recorded, but too long after your Punch In to count. HR will check the day.',
                default => 'You are punched out.',
            },
            'data' => $this->state($employee->fresh()),
        ], $result['created'] ? 201 : 200);
    }

    private function employee(Request $request): Employee
    {
        $employee = Employee::where('user_id', $request->user()->id)->first();
        abort_unless($employee !== null, 404, 'No employee record linked to your account.');

        return $employee;
    }

    private function state(Employee $employee): array
    {
        $today = BusinessTime::today();

        return [
            'today' => $today->format('Y-m-d'),
            'can_punch' => $employee->status === 'active' && $employee->isEmployedOn($today),
            'open' => $this->gps->openSession($employee)?->summary(),
            // Today's, and a night shift that is still open or ended today.
            'sessions' => AttendanceSession::where('employee_id', $employee->id)
                ->where(fn ($q) => $q->where('work_date', $today->format('Y-m-d'))
                    ->orWhereNotNull('active_key')
                    ->orWhere('ended_at', '>=', Carbon::parse($today->format('Y-m-d'), BusinessTime::timezone())->utc()))->orderBy('id')->get()->map->summary(),
        ];
    }

    private function forReview(AttendanceSession $session, Request $request, $machinePunches): array
    {
        return $session->summary() + [
            'employee' => [
                'id' => $session->employee_id,
                'code' => $session->employee->employee_code,
                'name' => $session->employee->full_name,
            ],
            'is_own' => $session->employee->user_id === $request->user()->id,
            'reviewed_by' => $session->reviewer?->name,
            'reviewed_at' => $session->reviewed_at?->toIso8601String(),
            'machine_punches' => $machinePunches->map(fn ($p) => $p->punch_datetime->format('H:i'))->values(),
            'events' => $session->events->map(fn (AttendanceEvent $e) => [
                'type' => $e->type,
                'source' => $e->source,
                'time' => BusinessTime::local($e->recorded_at)->format('H:i'),
                'date' => BusinessTime::local($e->recorded_at)->format('Y-m-d'),
                'phone_time' => BusinessTime::local($e->captured_at)->format('Y-m-d H:i:s'),
                'latitude' => $e->latitude,
                'longitude' => $e->longitude,
                'accuracy' => $e->accuracy_meters,
                'location_problem' => $e->location_problem,
                'note' => $e->note,
                'device' => $e->device,
                'user_agent' => $e->user_agent,
                'ip_address' => $e->ip_address,
            ]),
        ];
    }
}

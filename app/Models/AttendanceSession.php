<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Support\BusinessTime;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A Punch In and its Punch Out. Write through GpsAttendanceService. */
class AttendanceSession extends Model
{
    public const OPEN = 'open';

    public const CLOSED = 'closed';

    /** Never punched out: a later Punch In started a new session. */
    public const INCOMPLETE = 'incomplete';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'work_date' => DateOnly::class,
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'flags' => 'array',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(AttendanceEvent::class)->orderBy('id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** Waiting for a decision, or open for longer than a shift can last. */
    public function scopeNeedsAttention(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q
            ->where('review_status', 'pending')
            ->orWhere(fn (Builder $open) => $open->where('status', self::OPEN)->where('started_at', '<', now()->subSeconds(self::maxSeconds()))));
    }

    public function isFromEarlierDay(): bool
    {
        return $this->work_date->lt(BusinessTime::today());
    }

    private static function maxSeconds(): int
    {
        return (int) round(config('hrms.gps.max_session_hours') * 3600);
    }

    /** Longer than a shift can last, so the Punch Out was forgotten. */
    public function isTooLong(?CarbonInterface $until = null): bool
    {
        return $this->started_at->diffInSeconds($until ?? $this->ended_at ?? now()) > self::maxSeconds();
    }

    /** What the employee sees. Times are on the company's clock. */
    public function summary(): array
    {
        return [
            'id' => $this->id,
            'work_date' => $this->work_date->format('Y-m-d'),
            'status' => $this->status === self::OPEN && $this->isTooLong() ? self::INCOMPLETE : $this->status,
            'is_open' => $this->status === self::OPEN,
            'started' => BusinessTime::local($this->started_at)?->format('H:i'),
            'started_date' => BusinessTime::local($this->started_at)?->format('Y-m-d'),
            'ended' => BusinessTime::local($this->ended_at)?->format('H:i'),
            'ended_date' => BusinessTime::local($this->ended_at)?->format('Y-m-d'),
            'worked_minutes' => $this->worked_minutes,
            'flags' => $this->flags ?? [],
            'review_status' => $this->review_status,
            'review_note' => $this->review_note,
        ];
    }
}

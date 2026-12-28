<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Append-only. Write through App\Services\PayrollClassificationService. */
class PayrollClassification extends Model
{
    public const UPDATED_AT = null;

    /** Demonstration data: kept, but left out of reports and never paid. */
    public const DEMO = 'demo';

    /** Not confirmed as genuine: frozen until someone confirms it. */
    public const UNVERIFIED = 'unverified';

    public const LIVE = 'live';

    public const LABELS = [self::DEMO, self::UNVERIFIED, self::LIVE];

    protected $fillable = ['payroll_run_id', 'label', 'reason'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Payroll classifications cannot be changed. Add a new one.'));
        static::deleting(fn () => throw new LogicException('Payroll classifications cannot be deleted.'));
    }
}

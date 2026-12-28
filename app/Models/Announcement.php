<?php

namespace App\Models;

use App\Support\BusinessTime;
use App\Casts\DateOnly;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Announcement extends Model
{
    protected $fillable = [
        'title',
        'body',
        'priority',
        'status',
        'published_at',
        'expires_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'expires_at' => DateOnly::class,
        ];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(AnnouncementAttachment::class);
    }

    /** Visible to employees: published, not expired. */
    public function scopePublished(Builder $query): Builder
    {
        $today = BusinessTime::today();

        return $query
            ->where('status', 'published')
            ->where(function (Builder $q) {
                $q->whereNull('published_at')
                    ->orWhere('published_at', '<=', now());
            })
            ->where(function (Builder $q) use ($today) {
                $q->whereNull('expires_at')
                    ->orWhereDate('expires_at', '>=', $today);
            });
    }

    public function toListArray(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'body' => $this->body,
            'excerpt' => str($this->body)->limit(160)->toString(),
            'priority' => $this->priority,
            'status' => $this->status,
            'published_at' => $this->published_at?->toIso8601String(),
            'expires_at' => $this->expires_at?->format('Y-m-d'),
            'author_name' => $this->author?->name,
            'attachments_count' => $this->attachments_count ?? $this->attachments()->count(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }

    public function toDetailArray(): array
    {
        $data = $this->toListArray();
        $data['attachments'] = $this->attachments->map->toApiArray();

        return $data;
    }
}

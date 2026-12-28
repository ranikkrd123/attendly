<?php

namespace App\Models;

use App\Support\BusinessTime;
use App\Casts\DateOnly;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Notice extends Model
{
    protected $fillable = [
        'type',
        'title',
        'body',
        'category',
        'status',
        'is_pinned',
        'effective_date',
        'event_date',
        'event_end_date',
        'location',
        'published_at',
        'expires_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'is_pinned' => 'boolean',
            'effective_date' => DateOnly::class,
            'event_date' => DateOnly::class,
            'event_end_date' => DateOnly::class,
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
        return $this->hasMany(NoticeAttachment::class);
    }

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

    public function scopeOfType(Builder $query, string $type): Builder
    {
        return $query->where('type', $type);
    }

    public function toListArray(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'title' => $this->title,
            'body' => $this->body,
            'excerpt' => str($this->body)->limit(160)->toString(),
            'category' => $this->category,
            'status' => $this->status,
            'is_pinned' => $this->is_pinned,
            'effective_date' => $this->effective_date?->format('Y-m-d'),
            'event_date' => $this->event_date?->format('Y-m-d'),
            'event_end_date' => $this->event_end_date?->format('Y-m-d'),
            'location' => $this->location,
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

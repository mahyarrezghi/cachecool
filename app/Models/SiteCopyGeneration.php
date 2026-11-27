<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'site_id', 'user_id', 'status', 'options', 'brief', 'generated', 'previous',
    'model', 'prompt_version', 'current_page', 'total_pages', 'error',
    'started_at', 'applied_at', 'undone_at',
])]
class SiteCopyGeneration extends Model
{
    public const STATUS_QUEUED = 'queued';

    public const STATUS_RUNNING = 'running';

    public const STATUS_APPLIED = 'applied';

    public const STATUS_FAILED = 'failed';

    public const STATUS_UNDONE = 'undone';

    protected function casts(): array
    {
        return [
            'options' => 'array',
            'brief' => 'array',
            'generated' => 'array',
            'previous' => 'array',
            'started_at' => 'datetime',
            'applied_at' => 'datetime',
            'undone_at' => 'datetime',
        ];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isRunning(): bool
    {
        return in_array($this->status, [self::STATUS_QUEUED, self::STATUS_RUNNING], true);
    }

    public function canUndo(): bool
    {
        return $this->status === self::STATUS_APPLIED && $this->previous !== null;
    }
}

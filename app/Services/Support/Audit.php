<?php

namespace App\Services\Support;

use App\Models\ActivityLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class Audit
{
    /**
     * @param  array<string, mixed>  $metadata
     */
    public static function record(string $action, Model|string|null $subject = null, array $metadata = []): void
    {
        ActivityLog::create([
            'user_id' => Auth::id(),
            'action' => $action,
            'subject_type' => $subject instanceof Model ? $subject->getMorphClass() : null,
            'subject_id' => $subject instanceof Model ? $subject->getKey() : null,
            'metadata' => $metadata === [] ? null : $metadata,
            'ip' => app()->runningInConsole() ? null : request()->ip(),
        ]);
    }
}

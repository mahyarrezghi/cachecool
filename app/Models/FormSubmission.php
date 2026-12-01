<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['site_id', 'page_path', 'data', 'ip', 'user_agent', 'read_at', 'is_spam', 'spam_score', 'spam_checked_at', 'intent', 'urgency'])]
class FormSubmission extends Model
{
    /**
     * @var list<string>
     */
    public const INTENTS = ['quote', 'question', 'complaint', 'job', 'sales', 'other'];

    /**
     * @var list<string>
     */
    public const URGENCIES = ['now', 'soon', 'later'];

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'read_at' => 'datetime',
            'is_spam' => 'boolean',
            'spam_score' => 'float',
            'spam_checked_at' => 'datetime',
        ];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public static function unreadForUser(int $userId): int
    {
        return static::query()
            ->where('is_spam', false)
            ->whereNull('read_at')
            ->whereHas('site', fn ($query) => $query->where('user_id', $userId))
            ->count();
    }

    public function sender(): string
    {
        return (string) (data_get($this->data, 'name')
            ?: $this->contactEmail()
            ?: $this->contactPhone()
            ?: 'Unknown sender');
    }

    public function contactEmail(): ?string
    {
        $email = (string) (data_get($this->data, 'email') ?? '');

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    public function contactPhone(): ?string
    {
        $phone = trim((string) (data_get($this->data, 'phone') ?? ''));

        return $phone !== '' ? $phone : null;
    }
}

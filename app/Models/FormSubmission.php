<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['site_id', 'page_path', 'data', 'ip', 'user_agent'])]
class FormSubmission extends Model
{
    protected function casts(): array
    {
        return [
            'data' => 'array',
        ];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function sender(): string
    {
        return (string) (data_get($this->data, 'name')
            ?: data_get($this->data, 'email')
            ?: 'Unknown sender');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['site_id', 'path', 'template_file', 'title', 'content', 'seo', 'is_published'])]
class SitePage extends Model
{
    protected function casts(): array
    {
        return [
            'content' => 'array',
            'seo' => 'array',
            'is_published' => 'boolean',
        ];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function url(): string
    {
        return $this->site->pathUrl($this->path);
    }

    public function seo(string $key, mixed $default = null): mixed
    {
        return data_get($this->seo ?? [], $key, $default);
    }
}

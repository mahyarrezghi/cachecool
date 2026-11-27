<?php

namespace App\Models;

use App\Services\Sites\StaticPageCache;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['site_id', 'path', 'template_file', 'title', 'content', 'seo', 'is_published'])]
class SitePage extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        static::saved(function (SitePage $page) {
            app(StaticPageCache::class)->forgetPage($page->site_id, $page->path, $page->getOriginal('path'));
        });

        static::deleted(function (SitePage $page) {
            app(StaticPageCache::class)->forgetPage($page->site_id, $page->path);
        });
    }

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

<?php

namespace App\Services\Sites;

use App\Models\Site;
use App\Models\User;
use App\Services\Templates\TemplateRepository;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;

class MainSite
{
    private const ID_KEY = 'main_site_id';

    private const ENABLED_KEY = 'main_site_enabled';

    public function __construct(
        private TemplateRepository $templates,
        private StaticPageCache $staticCache,
    ) {}

    public function site(): ?Site
    {
        $id = Settings::get(self::ID_KEY);

        return $id ? Site::find((int) $id) : null;
    }

    public function isEnabled(): bool
    {
        return filter_var(Settings::get(self::ENABLED_KEY), FILTER_VALIDATE_BOOLEAN);
    }

    public function enabledSite(): ?Site
    {
        return $this->isEnabled() ? $this->site() : null;
    }

    public function useTemplate(string $slug, User $owner): Site
    {
        return DB::transaction(function () use ($slug, $owner) {
            $site = $this->site() ?? $this->create($slug, $owner);

            if ($site->template_slug !== $slug) {
                $site->pages()->delete();
                $site->template_slug = $slug;

                $settings = $site->settings ?? [];
                unset($settings['colors']);
                $site->settings = $settings;
                $site->save();

                $this->createPages($site);
            }

            Settings::set(self::ID_KEY, (string) $site->id);
            Settings::set(self::ENABLED_KEY, '1');

            return $site;
        });
    }

    public function disable(): void
    {
        Settings::set(self::ENABLED_KEY, '0');

        if ($site = $this->site()) {
            $this->staticCache->forgetSite($site);
        }
    }

    private function create(string $slug, User $owner): Site
    {
        $site = $owner->sites()->create([
            'name' => 'Main site',
            'slug' => $this->uniqueSlug(),
            'template_slug' => $slug,
            'settings' => [],
        ]);

        $this->createPages($site);

        return $site;
    }

    private function createPages(Site $site): void
    {
        foreach ($this->templates->pages($site->template_slug) as $page) {
            $site->pages()->create([
                'path' => $page['path'],
                'template_file' => $page['file'],
                'title' => $page['name'] ?? $page['title'],
            ]);
        }
    }

    private function uniqueSlug(): string
    {
        $base = 'main-site';
        $slug = $base;
        $suffix = 2;

        while (Site::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }
}

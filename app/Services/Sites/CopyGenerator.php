<?php

namespace App\Services\Sites;

use App\Jobs\GenerateSiteCopy;
use App\Models\Site;
use App\Models\SiteCopyGeneration;
use App\Models\SitePage;
use App\Models\User;
use App\Services\Ai\AiClient;
use App\Services\Templates\CopyPrompt;
use App\Support\AiSettings;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class CopyGenerator
{
    public function __construct(
        private AiClient $ai,
        private CopyPrompt $prompt,
        private SiteContent $content,
        private SiteBrief $brief,
    ) {}

    public function queue(Site $site, User $user, array $options = []): SiteCopyGeneration
    {
        if (! $this->ai->isConfigured()) {
            throw ValidationException::withMessages([
                'copy' => 'The copy assistant is not available right now.',
            ]);
        }

        if (! $this->brief->isComplete($site)) {
            throw ValidationException::withMessages([
                'copy' => 'Answer the website questions first.',
            ]);
        }

        if ($site->pages()->count() === 0) {
            throw ValidationException::withMessages([
                'copy' => 'This website has no pages to write.',
            ]);
        }

        $running = SiteCopyGeneration::query()
            ->where('site_id', $site->id)
            ->whereIn('status', [SiteCopyGeneration::STATUS_QUEUED, SiteCopyGeneration::STATUS_RUNNING])
            ->where('created_at', '>=', now()->subMinutes(30))
            ->latest('id')
            ->first();

        if ($running) {
            return $running;
        }

        $mode = ($options['mode'] ?? 'safe') === 'all' ? 'all' : 'safe';
        $total = min(
            $site->pages()->count(),
            max(1, (int) config('ai.max_pages', 12))
        );

        $generation = SiteCopyGeneration::create([
            'site_id' => $site->id,
            'user_id' => $user->id,
            'status' => SiteCopyGeneration::STATUS_QUEUED,
            'options' => ['mode' => $mode],
            'brief' => $this->brief->payload($site),
            'model' => app(AiSettings::class)->model(),
            'prompt_version' => (int) config('ai.prompt_version', 1),
            'current_page' => 0,
            'total_pages' => $total,
        ]);

        GenerateSiteCopy::dispatch($generation->id);

        return $generation;
    }

    public function run(SiteCopyGeneration $generation): void
    {
        if (! in_array($generation->status, [SiteCopyGeneration::STATUS_QUEUED, SiteCopyGeneration::STATUS_RUNNING], true)) {
            return;
        }

        $generation->update([
            'status' => SiteCopyGeneration::STATUS_RUNNING,
            'started_at' => now(),
            'error' => null,
            'current_page' => 0,
        ]);

        try {
            $site = $generation->site()->with('pages')->firstOrFail();
            $pages = $site->pages->take(max(1, (int) config('ai.max_pages', 12)))->values();
            $mode = ($generation->options['mode'] ?? 'safe') === 'all' ? 'all' : 'safe';
            $brief = is_array($generation->brief) ? $generation->brief : $this->brief->payload($site);
            $sharedKeys = array_flip($this->prompt->sharedKeys($site));
            $maxTokens = (int) config('ai.max_tokens', 0);
            $results = [];

            foreach ($pages as $index => $page) {
                $fieldMap = $this->prompt->fieldMap($page);

                if ($page->path !== '/') {
                    $fieldMap['fields'] = array_values(array_filter(
                        $fieldMap['fields'],
                        fn (array $field) => ! isset($sharedKeys[$field['key']])
                    ));
                    $fieldMap['lists'] = array_values(array_filter(
                        $fieldMap['lists'],
                        fn (array $field) => ! isset($sharedKeys[$field['key']])
                    ));
                }

                if ($fieldMap['fields'] === [] && $fieldMap['lists'] === []) {
                    $results[$page->id] = $this->emptyResult();
                    $generation->update(['current_page' => $index + 1]);

                    continue;
                }

                $response = $this->ai->generate(
                    $this->prompt->systemPrompt(),
                    $this->prompt->payload($site, $page, $brief, $fieldMap),
                    $maxTokens > 0 ? $maxTokens : null,
                );

                $results[$page->id] = $this->normalize($response, $fieldMap);

                $generation->update(['current_page' => $index + 1]);
            }

            $previous = ['pages' => [], 'site_description' => $site->description];

            foreach ($site->pages as $page) {
                $previous['pages'][$page->id] = [
                    'content' => $page->content,
                    'seo' => $page->seo,
                ];
            }

            $last = $this->lastAppliedPages($site, $generation);
            $applied = DB::transaction(function () use ($site, $pages, $results, $sharedKeys, $mode, $last) {
                return $this->apply($site, $pages, $results, array_keys($sharedKeys), $mode, $last);
            });

            try {
                $applied['kept'] = $this->keptDefaults($site, array_keys($sharedKeys));
            } catch (\Throwable $e) {
                Log::warning('Could not audit the template text left in place', [
                    'generation' => $generation->id,
                    'site' => $site->id,
                    'error' => $e->getMessage(),
                ]);

                $applied['kept'] = ['pages' => [], 'count' => 0];
            }

            $generation->update([
                'status' => SiteCopyGeneration::STATUS_APPLIED,
                'generated' => $applied,
                'previous' => $previous,
                'applied_at' => now(),
                'current_page' => $pages->count(),
                'total_pages' => $pages->count(),
                'error' => null,
            ]);

            app(StaticPageCache::class)->forgetForSiteId($site->id);
        } catch (\Throwable $e) {
            Log::error('Could not generate website copy', [
                'generation' => $generation->id,
                'site' => $generation->site_id,
                'error' => $e->getMessage(),
            ]);

            $generation->update([
                'status' => SiteCopyGeneration::STATUS_FAILED,
                'error' => mb_substr($e->getMessage(), 0, 1000),
            ]);
        }
    }

    public function undo(SiteCopyGeneration $generation): void
    {
        if (! $generation->canUndo()) {
            throw ValidationException::withMessages([
                'copy' => 'There is nothing to undo for this update.',
            ]);
        }

        $site = $generation->site()->with('pages')->firstOrFail();

        $latest = SiteCopyGeneration::query()
            ->where('site_id', $site->id)
            ->where('status', SiteCopyGeneration::STATUS_APPLIED)
            ->latest('id')
            ->first();

        if ($latest?->id !== $generation->id) {
            throw ValidationException::withMessages([
                'copy' => 'Only the most recent copy update can be undone.',
            ]);
        }

        $previous = is_array($generation->previous) ? $generation->previous : [];

        DB::transaction(function () use ($site, $generation, $previous) {
            foreach ($site->pages as $page) {
                $snapshot = $previous['pages'][$page->id] ?? null;

                if (! is_array($snapshot)) {
                    continue;
                }

                $page->content = is_array($snapshot['content'] ?? null) ? $snapshot['content'] : [];
                $page->seo = is_array($snapshot['seo'] ?? null) ? $snapshot['seo'] : [];
                $page->saveQuietly();
            }

            $site->description = array_key_exists('site_description', $previous)
                ? $previous['site_description']
                : $site->description;
            $site->saveQuietly();

            $generation->update([
                'status' => SiteCopyGeneration::STATUS_UNDONE,
                'undone_at' => now(),
            ]);
        });

        app(StaticPageCache::class)->forgetForSiteId($site->id);
    }

    /**
     * @param  array<string, mixed>  $response
     * @param  array{fields: list<array<string, mixed>>, lists: list<array<string, mixed>>}  $fieldMap
     * @return array{fields: array<string, string>, lists: array<string, list<array<string, mixed>>>, tagline: ?string, seo_title: ?string, description: ?string}
     */
    private function normalize(array $response, array $fieldMap): array
    {
        $allowedFields = collect($fieldMap['fields'])->keyBy('key');
        $fields = [];

        foreach ((array) ($response['fields'] ?? []) as $key => $value) {
            $field = $allowedFields->get($key);

            if (! $field || ! is_string($value)) {
                continue;
            }

            $clamped = $this->prompt->clamp($value, (int) ($field['max_chars'] ?? 240));

            if ($clamped !== null) {
                $fields[(string) $key] = $clamped;
            }
        }

        $allowedLists = collect($fieldMap['lists'])->keyBy('key');
        $lists = [];

        foreach ((array) ($response['lists'] ?? []) as $key => $items) {
            $list = $allowedLists->get($key);

            if (! $list || ! is_array($items)) {
                continue;
            }

            $clean = $this->cleanList($items, $list);

            if ($clean !== []) {
                $lists[(string) $key] = $clean;
            }
        }

        return [
            'fields' => $fields,
            'lists' => $lists,
            'tagline' => is_string($response['tagline'] ?? null)
                ? $this->prompt->clamp($response['tagline'], 120)
                : null,
            'seo_title' => is_string($response['seo_title'] ?? null)
                ? $this->prompt->clamp($response['seo_title'], 70)
                : null,
            'description' => is_string($response['description'] ?? null)
                ? $this->prompt->clamp($response['description'], 160)
                : null,
        ];
    }

    /**
     * @param  list<mixed>  $items
     * @param  array<string, mixed>  $list
     * @return list<array<string, mixed>>
     */
    private function cleanList(array $items, array $list): array
    {
        $variants = collect($list['variants'] ?? [])->keyBy('id');

        if ($variants->isEmpty()) {
            return [];
        }

        $clean = [];

        foreach (array_slice($items, 0, (int) ($list['max_items'] ?? 12)) as $item) {
            if (! is_array($item)) {
                continue;
            }

            $variant = $variants->get(is_string($item['_variant'] ?? null) ? $item['_variant'] : '') ?? $variants->first();
            $row = ['_variant' => $variant['id']];

            foreach ((array) ($variant['fields'] ?? []) as $sub) {
                $value = $item[$sub['key']] ?? null;

                if (! is_string($value)) {
                    continue;
                }

                $clamped = $this->prompt->clamp($value, (int) ($sub['max_chars'] ?? 240));

                if ($clamped !== null) {
                    $row[(string) $sub['key']] = $clamped;
                }
            }

            if (count($row) > 1) {
                $clean[] = $row;
            }
        }

        return $clean;
    }

    /**
     * @param  Collection<int, SitePage>  $pages
     * @param  array<int, array<string, mixed>>  $results
     * @param  list<string>  $sharedKeys
     * @param  array<int, array<string, mixed>>  $last
     * @return array{pages: array<int, array<string, mixed>>, seo: array<int, array<string, mixed>>, site: array<string, mixed>}
     */
    private function apply(Site $site, Collection $pages, array $results, array $sharedKeys, string $mode, array $last): array
    {
        $shared = array_flip($sharedKeys);
        $values = [];
        $applied = ['pages' => [], 'seo' => [], 'site' => ['description' => null]];
        $schema = [];

        foreach ($pages as $page) {
            $schema[$page->id] = collect($this->content->fieldsFor($page))->keyBy('key');
            $values[$page->id] = ['fields' => [], 'lists' => []];
            $applied['pages'][$page->id] = ['fields' => [], 'lists' => []];

            $result = $results[$page->id] ?? $this->emptyResult();

            foreach ($result['fields'] as $key => $value) {
                $field = $schema[$page->id]->get($key);

                if (! $field || ! $this->canReplace($page, $field, $last[$page->id]['fields'][$key] ?? null, $mode)) {
                    continue;
                }

                $values[$page->id]['fields'][$key] = $value;
                $applied['pages'][$page->id]['fields'][$key] = $value;
            }

            foreach ($result['lists'] as $key => $items) {
                $field = $schema[$page->id]->get($key);

                if (! $field || ! $this->canReplace($page, $field, $last[$page->id]['lists'][$key] ?? null, $mode)) {
                    continue;
                }

                $values[$page->id]['lists'][$key] = $items;
                $applied['pages'][$page->id]['lists'][$key] = $items;
            }
        }

        // Page-specific copy first, so shared copy can safely fan out afterwards.
        foreach ($pages as $page) {
            $pageValues = $page->path === '/'
                ? array_diff_key($values[$page->id]['fields'], $shared) + $values[$page->id]['lists']
                : $values[$page->id]['fields'] + $values[$page->id]['lists'];

            if ($pageValues !== []) {
                $this->content->save($page, $pageValues, false);
            }
        }

        $home = $pages->firstWhere('path', '/') ?? $pages->first();

        if ($home) {
            $sharedValues = array_intersect_key($values[$home->id]['fields'], $shared);

            if ($sharedValues !== []) {
                $this->content->save($home, $sharedValues, true);
            }
        }

        // SEO: only replace empty values or the previous assistant output in safe mode.
        foreach ($pages as $page) {
            $result = $results[$page->id] ?? $this->emptyResult();
            $existing = is_array($page->seo) ? $page->seo : [];
            $seo = $existing;

            if ($result['seo_title'] !== null && $this->canReplaceSeo($existing['title'] ?? null, $last[$page->id]['seo']['title'] ?? null, $mode)) {
                $seo['title'] = $result['seo_title'];
                $applied['seo'][$page->id]['title'] = $result['seo_title'];
            }

            if ($result['description'] !== null && $this->canReplaceSeo($existing['description'] ?? null, $last[$page->id]['seo']['description'] ?? null, $mode)) {
                $seo['description'] = $result['description'];
                $applied['seo'][$page->id]['description'] = $result['description'];
            }

            if ($seo !== $existing) {
                $this->content->saveSeo($page, $seo);
            }
        }

        if ($home) {
            $homeResult = $results[$home->id] ?? $this->emptyResult();
            $description = $homeResult['description'] ?? $homeResult['tagline'];

            if ($description !== null && trim((string) $site->description) === '') {
                $site->description = $description;
                $site->saveQuietly();
                $applied['site']['description'] = $description;
            }
        }

        return $applied;
    }

    /**
     * Content fields the assistant could write but which still show the template text.
     *
     * @param  list<string>  $sharedKeys
     * @return array{pages: list<array{id: int, path: string, title: string, labels: list<string>}>, count: int}
     */
    private function keptDefaults(Site $site, array $sharedKeys): array
    {
        $shared = array_flip($sharedKeys);
        $pages = [];
        $count = 0;

        foreach ($site->pages()->get() as $page) {
            $map = $this->prompt->fieldMap($page);

            if ($page->path !== '/') {
                foreach (['fields', 'lists'] as $type) {
                    $map[$type] = array_values(array_filter(
                        $map[$type],
                        fn (array $entry) => ! isset($shared[$entry['key']])
                    ));
                }
            }

            $schema = collect($this->content->fieldsFor($page))->keyBy('key');
            $content = is_array($page->content) ? $page->content : [];
            $labels = [];

            foreach (array_merge($map['fields'], $map['lists']) as $entry) {
                $key = (string) $entry['key'];
                $field = $schema->get($key);

                if (! $field) {
                    continue;
                }

                $default = $field['type'] === 'list'
                    ? ($field['default_items'] ?? [])
                    : ($field['default'] ?? null);
                $current = $content[$key] ?? null;

                if ($current === null || $current == $default) {
                    $label = trim((string) ($field['label'] ?? ''));
                    $labels[] = $label !== '' ? $label : $key;
                }
            }

            $labels = array_values(array_unique($labels));
            $count += count($labels);

            if ($labels !== []) {
                $pages[] = [
                    'id' => $page->id,
                    'path' => $page->path,
                    'title' => $page->title,
                    'labels' => $labels,
                ];
            }
        }

        return ['pages' => $pages, 'count' => $count];
    }

    /**
     * @param  array<string, mixed>  $field
     */
    private function canReplace(SitePage $page, array $field, mixed $lastValue, string $mode): bool
    {
        if ($mode === 'all') {
            return true;
        }

        $key = (string) $field['key'];
        $content = is_array($page->content) ? $page->content : [];

        if (! array_key_exists($key, $content)) {
            return true;
        }

        $current = $content[$key];
        $default = $field['type'] === 'list'
            ? ($field['default_items'] ?? [])
            : ($field['default'] ?? null);

        if ($current == $default) {
            return true;
        }

        return $lastValue !== null && $current == $lastValue;
    }

    private function canReplaceSeo(mixed $current, mixed $last, string $mode): bool
    {
        if ($mode === 'all') {
            return true;
        }

        if (! is_string($current) || trim($current) === '') {
            return true;
        }

        return is_string($last) && $last !== '' && $current === $last;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function lastAppliedPages(Site $site, SiteCopyGeneration $current): array
    {
        $last = SiteCopyGeneration::query()
            ->where('site_id', $site->id)
            ->where('status', SiteCopyGeneration::STATUS_APPLIED)
            ->where('id', '<', $current->id)
            ->latest('id')
            ->first();

        $pages = $last && is_array($last->generated)
            ? ($last->generated['pages'] ?? [])
            : [];

        return is_array($pages) ? $pages : [];
    }

    /**
     * @return array{fields: array<string, string>, lists: array<string, list<array<string, mixed>>>, tagline: ?string, seo_title: ?string, description: ?string}
     */
    private function emptyResult(): array
    {
        return [
            'fields' => [],
            'lists' => [],
            'tagline' => null,
            'seo_title' => null,
            'description' => null,
        ];
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Site;
use App\Models\SitePage;
use App\Services\Sites\SiteContent;
use App\Services\Templates\TemplateRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EditorController extends Controller
{
    public function __construct(
        private SiteContent $content,
        private TemplateRepository $templates,
    ) {}

    public function show(Site $site, ?SitePage $page = null): View
    {
        $this->authorize('update', $site);
        $site->load('pages');

        $page ??= $site->pages->firstWhere('path', '/') ?? $site->pages->first();

        abort_unless($page && $page->site_id === $site->id, 404);

        $fields = $this->content->fieldsFor($page);
        $values = $this->content->valuesFor($page);
        $sharedKeys = $this->sharedKeys($site, $page);

        $sections = collect($fields)->groupBy('section_key')->map(function ($group) {
            return [
                'key' => $group->first()['section_key'],
                'label' => $group->first()['section_label'],
                'fields' => $group->values(),
            ];
        })->values();

        return view('sites.editor', [
            'site' => $site,
            'page' => $page,
            'fields' => $fields,
            'values' => $values,
            'sections' => $sections,
            'sharedKeys' => $sharedKeys,
            'colors' => $this->content->colorsFor($site, $page),
            'previewUrl' => route('sites.preview', [$site, $page]),
            'seo' => $page->seo ?? [],
        ]);
    }

    public function save(Request $request, Site $site, SitePage $page): JsonResponse
    {
        $this->authorize('update', $site);
        abort_unless($page->site_id === $site->id, 404);

        $data = $request->validate([
            'values' => ['present', 'array'],
            'shared' => ['boolean'],
            'colors' => ['sometimes', 'array'],
            'colors.*' => ['nullable', 'string', 'max:32'],
        ]);

        $this->content->save($page, $data['values'], (bool) ($data['shared'] ?? false));

        if (array_key_exists('colors', $data)) {
            $this->content->saveColors($site, $page, $data['colors']);
        }

        return response()->json(['ok' => true, 'saved_at' => now()->toIso8601String()]);
    }

    public function saveSeo(Request $request, Site $site, SitePage $page): RedirectResponse
    {
        $this->authorize('update', $site);
        abort_unless($page->site_id === $site->id, 404);

        $data = $request->validate([
            'title' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:500'],
            'og_image' => ['nullable', 'string', 'max:2048'],
            'noindex' => ['nullable', 'boolean'],
        ]);

        $this->content->saveSeo($page, $data);

        return redirect()
            ->route('sites.editor', [$site, $page])
            ->with('status', 'SEO settings saved.');
    }

    /**
     * @return list<string>
     */
    private function sharedKeys(Site $site, SitePage $page): array
    {
        $own = collect($this->content->fieldsFor($page))->keyBy('key');
        $keys = [];

        foreach ($site->pages as $other) {
            if ($other->id === $page->id) {
                continue;
            }

            foreach ($this->content->fieldsFor($other) as $field) {
                $ownField = $own->get($field['key']);

                if (! $ownField) {
                    continue;
                }

                if (($ownField['type'] ?? '') === 'list') {
                    if ($field['type'] === 'list' && ($ownField['shared'] ?? false)) {
                        $keys[$field['key']] = true;
                    }

                    continue;
                }

                if ($ownField['default'] === $field['default']) {
                    $keys[$field['key']] = true;
                }
            }
        }

        return array_keys($keys);
    }
}

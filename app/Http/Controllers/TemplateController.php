<?php

namespace App\Http\Controllers;

use App\Services\Sites\StaticPageCache;
use App\Services\Templates\Renderer;
use App\Services\Templates\TemplateRepository;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\View\View;

class TemplateController extends Controller
{
    public function __construct(private TemplateRepository $templates) {}

    public function index(Request $request): View
    {
        $all = collect($this->templates->all());
        $disabled = $this->templates->disabledSlugs();

        $search = trim((string) $request->query('q'));
        $status = (string) $request->query('status');
        $status = in_array($status, ['enabled', 'disabled'], true) ? $status : '';
        $category = trim((string) $request->query('category'));
        $view = $request->query('view') === 'list' ? 'list' : 'grid';

        $filtered = $all
            ->when($search !== '', function ($templates) use ($search) {
                $needle = mb_strtolower($search);

                return $templates->filter(function (array $template) use ($needle) {
                    foreach ([$template['name'], $template['slug'], $template['description'], $template['category']] as $value) {
                        if (is_string($value) && str_contains(mb_strtolower($value), $needle)) {
                            return true;
                        }
                    }

                    return false;
                });
            })
            ->when($status !== '', fn ($templates) => $templates->filter(
                fn (array $template) => $status === 'disabled'
                    ? in_array($template['slug'], $disabled, true)
                    : ! in_array($template['slug'], $disabled, true)
            ))
            ->when($category !== '', fn ($templates) => $templates->where('category', $category))
            ->values();

        $page = Paginator::resolveCurrentPage();

        $templates = (new LengthAwarePaginator(
            $filtered->forPage($page, 12)->values(),
            $filtered->count(),
            12,
            $page,
            ['path' => $request->url()]
        ))->withQueryString();

        return view('templates.index', [
            'templates' => $templates,
            'disabled' => $disabled,
            'search' => $search,
            'status' => $status,
            'category' => $category,
            'categories' => $all->pluck('category')->filter()->unique()->sort()->values()->all(),
            'view' => $view,
        ]);
    }

    public function toggle(string $template): RedirectResponse
    {
        abort_unless($this->templates->exists($template), 404);

        if ($this->templates->isEnabled($template) && count($this->templates->enabled()) <= 1) {
            return back()->with('status', 'Keep at least one template enabled for new sites.');
        }

        $this->templates->setEnabled($template, ! $this->templates->isEnabled($template));

        return back()->with('status', $this->templates->isEnabled($template)
            ? 'Template enabled for new sites.'
            : 'Template disabled for new sites.');
    }

    public function preview(Request $request, string $template, Renderer $renderer)
    {
        $data = $this->templates->find($template);

        if (! $data) {
            abort(404);
        }

        $pages = collect($data['pages']);
        $requestedPath = $request->query('page');

        if (is_string($requestedPath) && $requestedPath !== '') {
            $path = '/'.ltrim($requestedPath, '/');
            $page = $pages->firstWhere('path', $path);

            abort_if(! $page, 404);

            $file = $page['file'];
        } else {
            $file = (string) $request->query('file', '');

            if ($file === '' || ! $pages->pluck('file')->contains($file)) {
                $file = $data['pages'][0]['file'];
            }
        }

        $previewBase = route('templates.preview', ['template' => $template]);

        return response($renderer->renderTemplatePreview($template, $file, $previewBase))
            ->header('Cache-Control', 'no-store, private');
    }

    public function refresh(StaticPageCache $staticCache): RedirectResponse
    {
        $this->templates->invalidate();
        $staticCache->forgetAll();

        return back()->with('status', 'Template list refreshed and static page caches cleared.');
    }
}

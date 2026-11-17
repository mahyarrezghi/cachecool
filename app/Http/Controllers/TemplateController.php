<?php

namespace App\Http\Controllers;

use App\Services\Sites\StaticPageCache;
use App\Services\Templates\Renderer;
use App\Services\Templates\TemplateRepository;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TemplateController extends Controller
{
    public function __construct(private TemplateRepository $templates) {}

    public function index(): View
    {
        return view('templates.index', [
            'templates' => collect($this->templates->all()),
            'disabled' => $this->templates->disabledSlugs(),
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

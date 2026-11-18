<?php

namespace App\Http\Controllers;

use App\Services\Sites\MainSite;
use App\Services\Templates\Renderer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class MainSiteController extends Controller
{
    public function show(Request $request, MainSite $mainSite, Renderer $renderer): Response|RedirectResponse
    {
        $site = $mainSite->enabledSite();
        $path = $this->path($request);

        if (! $site) {
            return $path === '/' ? $this->legacyRedirect() : abort(404);
        }
        $page = $site->pages()
            ->where('path', $path)
            ->where('is_published', true)
            ->first();

        if (! $page) {
            return response($renderer->renderError($site), 404)
                ->header('Content-Type', 'text/html; charset=UTF-8')
                ->header('Cache-Control', 'no-store');
        }

        $html = $renderer->render($site, $page, $request->boolean('sent') ? ['sent' => true] : []);

        return response($html)
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('Cache-Control', 'no-cache, private');
    }

    private function legacyRedirect(): RedirectResponse
    {
        return auth()->check()
            ? redirect()->route('dashboard')
            : redirect()->route('login');
    }

    private function path(Request $request): string
    {
        $path = trim($request->path(), '/');
        $path = rawurldecode($path);

        return $path === '' ? '/' : '/'.$path;
    }
}

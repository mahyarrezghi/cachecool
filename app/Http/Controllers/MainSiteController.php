<?php

namespace App\Http\Controllers;

use App\Services\Sites\MainSite;
use App\Services\Sites\PageResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class MainSiteController extends Controller
{
    public function show(Request $request, MainSite $mainSite, PageResponse $pages): Response|RedirectResponse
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
            return $pages->notFound($site);
        }

        return $pages->render($site, $page, $request);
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

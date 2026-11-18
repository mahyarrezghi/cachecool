<?php

namespace App\Http\Controllers;

use App\Services\Sites\MainSite;
use App\Services\Sites\StaticPageCache;
use App\Services\Templates\Renderer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class MainSiteController extends Controller
{
    public function show(Request $request, MainSite $mainSite, Renderer $renderer, StaticPageCache $staticCache): Response|RedirectResponse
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

        $sent = $request->boolean('sent');
        $sentForm = is_string($request->query('form')) ? $request->query('form') : '';
        $host = $staticCache->cacheHostFor($site, $request->getHost());

        $html = $sent ? null : $staticCache->cachedHtml($site, $page, $host);
        $lastModified = $sent ? null : $staticCache->lastModified($site, $page, $host);

        if ($html === null) {
            $html = $renderer->render($site, $page, $sent ? ['sent' => true, 'sent_form' => $sentForm] : []);

            if (! $sent) {
                $staticCache->store($site, $page, $host, $html);
                $lastModified = time();
            }
        }

        $etag = '"'.md5($html).'"';

        if (! $sent && $request->headers->get('If-None-Match') === $etag) {
            return response('', 304, ['ETag' => $etag]);
        }

        $cacheControl = $staticCache->enabled()
            ? 'public, max-age='.$staticCache->maxAge()
            : 'no-cache, private';

        return response($html)
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('Cache-Control', $cacheControl)
            ->header('ETag', $etag)
            ->header('Last-Modified', gmdate('D, d M Y H:i:s', $lastModified ?? time()).' GMT');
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

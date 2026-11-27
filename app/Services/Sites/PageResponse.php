<?php

namespace App\Services\Sites;

use App\Models\Site;
use App\Models\SitePage;
use App\Services\Templates\Renderer;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PageResponse
{
    public function __construct(
        private Renderer $renderer,
        private StaticPageCache $staticCache,
    ) {}

    public function render(Site $site, SitePage $page, Request $request): Response
    {
        $sent = $request->boolean('sent');
        $sentForm = is_string($request->query('form')) ? $request->query('form') : '';
        $host = $this->staticCache->cacheHostFor($site, $request->getHost());

        $html = $sent ? null : $this->staticCache->cachedHtml($site, $page, $host);
        $lastModified = $sent ? null : $this->staticCache->lastModified($site, $page, $host);

        if ($html === null) {
            $html = $this->renderer->render($site, $page, $sent ? ['sent' => true, 'sent_form' => $sentForm] : []);

            if (! $sent) {
                $this->staticCache->store($site, $page, $host, $html);
                $lastModified = time();
            }
        }

        $etag = '"'.md5($html).'"';

        if (! $sent && $request->headers->get('If-None-Match') === $etag) {
            return response('', 304, ['ETag' => $etag]);
        }

        $cacheControl = $this->staticCache->enabled()
            && (! $this->staticCache->isAppHost($request->getHost()) || $site->isMainSite())
            ? 'public, max-age='.$this->staticCache->maxAge()
            : 'no-cache, private';

        return response($html)
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('Cache-Control', $cacheControl)
            ->header('ETag', $etag)
            ->header('Last-Modified', gmdate('D, d M Y H:i:s', $lastModified ?? time()).' GMT');
    }

    public function notFound(Site $site): Response
    {
        return response($this->renderer->renderError($site), 404)
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('Cache-Control', 'no-store');
    }
}

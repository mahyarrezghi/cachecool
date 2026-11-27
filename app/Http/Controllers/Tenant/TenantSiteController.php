<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Services\Billing\PlanAccess;
use App\Services\Sites\MainSite;
use App\Services\Sites\SiteLocator;
use App\Services\Sites\StaticPageCache;
use App\Services\Templates\Renderer;
use App\Support\SiteSeo;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class TenantSiteController extends Controller
{
    public function __construct(
        private SiteLocator $locator,
        private Renderer $renderer,
        private StaticPageCache $staticCache,
        private PlanAccess $access,
        private MainSite $mainSite,
    ) {}

    public function page(Request $request): Response
    {
        $site = $this->site($request);

        if ($response = $this->unavailableResponse($request, $site)) {
            return $response;
        }

        $path = $this->path($request);
        $page = $site->pages()
            ->where('path', $path)
            ->where('is_published', true)
            ->first();

        if (! $page) {
            return $this->notFound($site);
        }

        $sent = $request->boolean('sent');
        $sentForm = is_string($request->query('form')) ? $request->query('form') : '';
        $host = $this->staticCache->cacheHostFor($site, $request->getHost());

        $html = $sent ? null : $this->staticCache->cachedHtml($site, $page, $host);
        $lastModified = $sent ? null : $this->staticCache->lastModified($site, $page, $host);

        if ($html === null) {
            $html = $sent
                ? $this->renderer->render($site, $page, ['sent' => true, 'sent_form' => $sentForm])
                : $this->renderer->render($site, $page);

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

    public function sitemap(Request $request): Response
    {
        $site = $this->site($request);

        if ($response = $this->unavailableResponse($request, $site)) {
            return $response;
        }

        $settings = SiteSeo::settings($site);

        abort_unless($settings['sitemap'], 404);

        $xml = $settings['sitemap_index']
            ? SiteSeo::sitemapIndexXml($site)
            : SiteSeo::sitemapXml($site);

        return response($xml)->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    public function sitemapPages(Request $request): Response
    {
        $site = $this->site($request);

        if ($response = $this->unavailableResponse($request, $site)) {
            return $response;
        }

        abort_unless(SiteSeo::isEnabled($site, 'sitemap'), 404);

        return response(SiteSeo::sitemapXml($site))
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    public function llms(Request $request): Response
    {
        $site = $this->site($request);

        if ($response = $this->unavailableResponse($request, $site)) {
            return $response;
        }

        abort_unless(SiteSeo::isEnabled($site, 'llms_txt'), 404);

        return response(SiteSeo::llmsTxt($site))
            ->header('Content-Type', 'text/plain; charset=UTF-8');
    }

    public function robots(Request $request): Response
    {
        $site = $this->site($request);

        if ($response = $this->unavailableResponse($request, $site)) {
            return $response;
        }

        $settings = SiteSeo::settings($site);
        $body = "User-agent: *\nAllow: /\nDisallow: /static/\n";

        if ($settings['sitemap']) {
            $body .= 'Sitemap: '.rtrim($site->primaryUrl(), '/')."/sitemap.xml\n";
        }

        return response($body)->header('Content-Type', 'text/plain; charset=UTF-8');
    }

    private function site(Request $request): Site
    {
        $site = $this->locator->locate($request);

        if (! $site && Str::lower($request->getHost()) === Str::lower(Site::appHost())) {
            $site = $this->mainSite->enabledSite();
        }

        abort_if(! $site, 404);

        return $site;
    }

    private function path(Request $request): string
    {
        $path = trim($request->path(), '/');
        $path = rawurldecode($path);

        return $path === '' ? '/' : '/'.$path;
    }

    private function unavailableResponse(Request $request, Site $site): ?Response
    {
        $customDomain = $this->isCustomDomainRequest($request, $site);

        if (! $this->access->siteCanServe($site, $customDomain)) {
            return $this->unavailable($site);
        }

        if ($this->domainPending($site, $customDomain)) {
            return $this->pending($site);
        }

        return null;
    }

    private function isCustomDomainRequest(Request $request, Site $site): bool
    {
        $host = Str::lower($request->getHost());

        if ($host === Str::lower(Site::appHost())) {
            return false;
        }

        $expected = Str::lower($site->slug.'.'.Site::baseDomain());

        return $host !== $expected;
    }

    private function domainPending(Site $site, bool $customDomain): bool
    {
        return $customDomain && ! $site->domain_verified_at;
    }

    private function pending(Site $site): Response
    {
        return response()
            ->view('site.pending', ['site' => $site], 503)
            ->header('Cache-Control', 'no-store');
    }

    private function notFound(Site $site): Response
    {
        $html = $this->renderer->renderError($site);

        return response($html, 404)
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('Cache-Control', 'no-store');
    }

    private function unavailable(Site $site): Response
    {
        return response()
            ->view('site.expired', ['site' => $site], 503)
            ->header('Cache-Control', 'no-store');
    }
}

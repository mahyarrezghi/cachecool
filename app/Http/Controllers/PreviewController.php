<?php

namespace App\Http\Controllers;

use App\Models\Site;
use App\Models\SitePage;
use App\Services\Templates\Renderer;

class PreviewController extends Controller
{
    public function show(Site $site, SitePage $page, Renderer $renderer)
    {
        $this->authorize('update', $site);
        abort_unless($page->site_id === $site->id, 404);

        return response($renderer->render($site, $page, ['preview' => true]))
            ->header('Cache-Control', 'no-store, private');
    }
}

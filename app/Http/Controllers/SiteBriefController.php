<?php

namespace App\Http\Controllers;

use App\Models\Site;
use App\Services\Sites\CopyGenerator;
use App\Services\Sites\SiteBrief;
use App\Support\AiSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SiteBriefController extends Controller
{
    public function __construct(
        private SiteBrief $brief,
        private AiSettings $ai,
        private CopyGenerator $generator,
    ) {}

    public function edit(Site $site): View
    {
        $this->authorize('update', $site);
        $site->load('pages');

        return view('sites.brief', [
            'site' => $site,
            'groups' => $this->brief->groups($site),
            'outline' => $this->brief->outline($site),
            'aiEnabled' => $this->ai->isConfigured(),
            'complete' => $this->brief->isComplete($site),
        ]);
    }

    public function update(Request $request, Site $site): RedirectResponse
    {
        $this->authorize('update', $site);

        $data = $request->validate($this->brief->rules($site));

        $this->brief->save($site, $data);

        if ($request->boolean('_generate')) {
            if (! $this->ai->isConfigured()) {
                return redirect()
                    ->route('sites.brief.edit', $site)
                    ->with('status', 'Answers saved. The copy assistant is not available right now.');
            }

            try {
                $this->generator->queue($site, $request->user(), ['mode' => 'safe']);
            } catch (ValidationException $e) {
                return back()->withInput()->withErrors($e->errors());
            }

            return redirect()
                ->route('sites.copy.show', $site)
                ->with('status', 'Writing your website. This can take a minute.');
        }

        return redirect()
            ->route('sites.brief.edit', $site)
            ->with('status', 'Answers saved.');
    }
}

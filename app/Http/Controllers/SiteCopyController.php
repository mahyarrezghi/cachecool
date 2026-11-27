<?php

namespace App\Http\Controllers;

use App\Models\Site;
use App\Models\SiteCopyGeneration;
use App\Services\Sites\CopyGenerator;
use App\Services\Sites\SiteBrief;
use App\Support\AiSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SiteCopyController extends Controller
{
    public function __construct(
        private SiteBrief $brief,
        private AiSettings $ai,
        private CopyGenerator $generator,
    ) {}

    public function show(Site $site): View
    {
        $this->authorize('update', $site);
        $site->load('pages');

        return view('sites.copy', [
            'site' => $site,
            'generation' => $site->copyGenerations()->latest('id')->first(),
            'aiEnabled' => $this->ai->isConfigured(),
            'complete' => $this->brief->isComplete($site),
        ]);
    }

    public function generate(Request $request, Site $site): RedirectResponse
    {
        $this->authorize('update', $site);

        $data = $request->validate([
            'mode' => ['nullable', Rule::in(['safe', 'all'])],
        ]);

        try {
            $this->generator->queue($site, $request->user(), $data);
        } catch (ValidationException $e) {
            return redirect()
                ->route('sites.copy.show', $site)
                ->withErrors($e->errors());
        }

        return redirect()
            ->route('sites.copy.show', $site)
            ->with('status', 'Writing your website. This can take a minute.');
    }

    public function status(Site $site): JsonResponse
    {
        $this->authorize('update', $site);
        $generation = $site->copyGenerations()->latest('id')->first();

        return response()->json([
            'status' => $generation?->status,
            'current' => (int) ($generation?->current_page ?? 0),
            'total' => (int) ($generation?->total_pages ?? 0),
            'error' => $generation?->error,
            'running' => $generation?->isRunning() ?? false,
        ]);
    }

    public function undo(Site $site): RedirectResponse
    {
        $this->authorize('update', $site);

        $generation = $site->copyGenerations()
            ->where('status', SiteCopyGeneration::STATUS_APPLIED)
            ->latest('id')
            ->first();

        abort_unless($generation, 404);

        try {
            $this->generator->undo($generation);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()
            ->route('sites.copy.show', $site)
            ->with('status', 'Your previous copy was restored.');
    }
}

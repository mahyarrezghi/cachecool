<?php

namespace App\Http\Controllers;

use App\Models\FormSubmission;
use App\Models\Site;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class SubmissionController extends Controller
{
    public function index(Site $site): View
    {
        $this->authorizeOwner($site);

        return view('sites.submissions', [
            'site' => $site,
            'submissions' => $site->submissions()->latest()->paginate(25),
        ]);
    }

    public function destroy(Site $site, FormSubmission $submission): RedirectResponse
    {
        $this->authorizeOwner($site);
        abort_unless($submission->site_id === $site->id, 404);

        $submission->delete();

        return back()->with('status', 'Submission deleted.');
    }

    private function authorizeOwner(Site $site): void
    {
        abort_unless($site->user_id === auth()->id(), 403);
    }
}

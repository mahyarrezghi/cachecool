<?php

namespace App\Http\Controllers;

use App\Models\FormSubmission;
use App\Models\Site;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SubmissionController extends Controller
{
    public function index(Request $request, Site $site): View
    {
        $this->authorizeOwner($site);

        $search = trim((string) $request->query('q'));

        $submissions = $site->submissions()
            ->when($search !== '', function ($query) use ($search) {
                $term = '%'.$search.'%';

                $query->where(fn ($query) => $query->where('data', 'like', $term)->orWhere('page_path', 'like', $term));
            })
            ->latest()
            ->paginate(25)
            ->withQueryString();

        $unreadIds = $submissions->getCollection()->whereNull('read_at')->pluck('id')->all();

        if ($unreadIds !== []) {
            $site->submissions()->whereIn('id', $unreadIds)->update(['read_at' => now()]);
        }

        return view('sites.submissions', [
            'site' => $site,
            'submissions' => $submissions,
            'unreadIds' => $unreadIds,
            'search' => $search,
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

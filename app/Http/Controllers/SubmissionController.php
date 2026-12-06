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

        $folder = $request->query('folder') === 'spam' ? 'spam' : 'inbox';
        $search = trim((string) $request->query('q'));
        $intent = $request->query('intent');
        $intent = is_string($intent) && in_array($intent, FormSubmission::INTENTS, true) ? $intent : '';

        $submissions = $site->submissions()
            ->where('is_spam', $folder === 'spam')
            ->when($intent !== '', fn ($query) => $query->where('intent', $intent))
            ->when($search !== '', function ($query) use ($search) {
                $term = '%'.$search.'%';

                $query->where(fn ($query) => $query->where('data', 'like', $term)->orWhere('page_path', 'like', $term));
            })
            ->latest()
            ->paginate(25)
            ->withQueryString();

        $unreadIds = $folder === 'inbox'
            ? $submissions->getCollection()->whereNull('read_at')->pluck('id')->all()
            : [];

        if ($unreadIds !== []) {
            $site->submissions()->whereIn('id', $unreadIds)->update(['read_at' => now()]);
        }

        return view('sites.submissions', [
            'site' => $site,
            'submissions' => $submissions,
            'unreadIds' => $unreadIds,
            'search' => $search,
            'folder' => $folder,
            'intent' => $intent,
            'inboxCount' => $site->submissions()->where('is_spam', false)->count(),
            'spamCount' => $site->submissions()->where('is_spam', true)->count(),
        ]);
    }

    public function spam(Request $request, Site $site, FormSubmission $submission): RedirectResponse
    {
        $this->authorizeOwner($site);
        abort_unless($submission->site_id === $site->id, 404);

        $spam = $request->boolean('spam');
        $submission->update(['is_spam' => $spam]);

        return back()->with('status', $spam ? 'Moved to spam.' : 'Moved to inbox.');
    }

    public function destroyAll(Site $site): RedirectResponse
    {
        $this->authorizeOwner($site);

        $deleted = $site->submissions()->where('is_spam', true)->delete();

        return back()->with('status', $deleted ? 'Spam deleted.' : 'No spam to delete.');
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

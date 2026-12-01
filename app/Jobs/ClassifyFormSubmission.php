<?php

namespace App\Jobs;

use App\Mail\ContactFormSubmission as ContactFormMail;
use App\Models\FormSubmission;
use App\Services\Ai\SpamClassifier;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class ClassifyFormSubmission implements ShouldQueue
{
    use Queueable;

    public int $timeout = 30;

    public int $tries = 1;

    public function __construct(public int $submissionId) {}

    public function handle(SpamClassifier $classifier): void
    {
        $submission = FormSubmission::with('site.pages')->find($this->submissionId);

        if (! $submission || $submission->spam_checked_at) {
            return;
        }

        $isSpam = false;
        $score = null;
        $intent = null;
        $urgency = null;

        try {
            $result = $classifier->classify($submission);

            if ($result !== null) {
                $isSpam = $result['spam'];
                $score = $result['score'];
                $intent = $result['intent'];
                $urgency = $result['urgency'];
            }
        } catch (\Throwable $e) {
            // Fail open: a provider problem must not hide a real lead.
            Log::warning('Spam detection failed; keeping the submission in the inbox', [
                'submission' => $this->submissionId,
                'error' => $e->getMessage(),
            ]);
        }

        $submission->update([
            'is_spam' => $isSpam,
            'spam_score' => $score,
            'spam_checked_at' => now(),
            'intent' => $intent,
            'urgency' => $urgency,
        ]);

        if (! $isSpam) {
            $this->notifyOwner($submission);
        }
    }

    private function notifyOwner(FormSubmission $submission): void
    {
        $site = $submission->site;

        if (! $site->contactEmailIsVerified()) {
            return;
        }

        try {
            Mail::to($site->contact_email)->queue((new ContactFormMail($site, $submission))->afterCommit());
        } catch (\Throwable $e) {
            Log::error('Could not send contact form email', [
                'site' => $site->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}

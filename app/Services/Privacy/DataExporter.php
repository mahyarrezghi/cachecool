<?php

namespace App\Services\Privacy;

use App\Models\ActivityLog;
use App\Models\Invoice;
use App\Models\Site;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

class DataExporter
{
    public function export(User $user): string
    {
        $path = tempnam(sys_get_temp_dir(), 'cachecool-export-');

        if ($path === false) {
            throw new RuntimeException('Could not create the export file.');
        }

        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not open the export archive.');
        }

        try {
            $this->addJson($zip, 'account.json', $this->account($user));
            $this->addJson($zip, 'sites.json', $this->sites($user));
            $this->addJson($zip, 'tickets.json', $this->tickets($user));
            $this->addJson($zip, 'invoices.json', $this->invoices($user));
            $this->addJson($zip, 'activity.json', $this->activity($user));
            $this->addFiles($zip, $user);
        } finally {
            $zip->close();
        }

        return $path;
    }

    /**
     * @return array<string, mixed>
     */
    private function account(User $user): array
    {
        $subscription = $user->subscription;

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'email_verified_at' => $user->email_verified_at?->toIso8601String(),
            'terms_accepted_at' => $user->terms_accepted_at?->toIso8601String(),
            'terms_version' => $user->terms_version,
            'created_at' => $user->created_at?->toIso8601String(),
            'updated_at' => $user->updated_at?->toIso8601String(),
            'subscription' => $subscription ? [
                'plan' => $subscription->plan?->name,
                'status' => $subscription->status,
                'interval' => $subscription->interval,
                'starts_at' => $subscription->starts_at?->toIso8601String(),
                'ends_at' => $subscription->ends_at?->toIso8601String(),
                'cancel_at_period_end' => (bool) $subscription->cancel_at_period_end,
            ] : null,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function sites(User $user): array
    {
        return $user->sites()
            ->with(['pages', 'submissions'])
            ->orderBy('id')
            ->get()
            ->map(fn (Site $site) => [
                'id' => $site->id,
                'uuid' => $site->uuid,
                'name' => $site->name,
                'description' => $site->description,
                'slug' => $site->slug,
                'template_slug' => $site->template_slug,
                'custom_domain' => $site->custom_domain,
                'domain_status' => $site->domain_status,
                'contact_email' => $site->contact_email,
                'contact_email_verified_at' => $site->contact_email_verified_at?->toIso8601String(),
                'settings' => $site->settings,
                'created_at' => $site->created_at?->toIso8601String(),
                'pages' => $site->pages->map(fn ($page) => [
                    'path' => $page->path,
                    'template_file' => $page->template_file,
                    'title' => $page->title,
                    'content' => $page->content,
                    'seo' => $page->seo,
                    'is_published' => (bool) $page->is_published,
                    'created_at' => $page->created_at?->toIso8601String(),
                    'updated_at' => $page->updated_at?->toIso8601String(),
                ])->values()->all(),
                'form_submissions' => $site->submissions->map(fn ($submission) => [
                    'page_path' => $submission->page_path,
                    'data' => $submission->data,
                    'ip' => $submission->ip,
                    'user_agent' => $submission->user_agent,
                    'read_at' => $submission->read_at?->toIso8601String(),
                    'created_at' => $submission->created_at?->toIso8601String(),
                ])->values()->all(),
            ])->values()->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function tickets(User $user): array
    {
        return $user->tickets()
            ->with(['replies.attachments', 'attachments'])
            ->orderBy('id')
            ->get()
            ->map(fn (Ticket $ticket) => [
                'ticket_number' => $ticket->ticket_number,
                'subject' => $ticket->subject,
                'message' => $ticket->message,
                'status' => $ticket->status,
                'created_at' => $ticket->created_at?->toIso8601String(),
                'updated_at' => $ticket->updated_at?->toIso8601String(),
                'attachments' => $ticket->attachments->whereNull('reply_id')->map(fn ($attachment) => [
                    'name' => $attachment->original_name,
                    'mime_type' => $attachment->mime_type,
                    'size' => $attachment->size,
                    'path' => 'files/'.$attachment->path,
                ])->values()->all(),
                'replies' => $ticket->replies->map(fn ($reply) => [
                    'author' => $reply->authorName(),
                    'author_type' => $reply->author_type,
                    'message' => $reply->message,
                    'created_at' => $reply->created_at?->toIso8601String(),
                    'attachments' => $reply->attachments->map(fn ($attachment) => [
                        'name' => $attachment->original_name,
                        'mime_type' => $attachment->mime_type,
                        'size' => $attachment->size,
                        'path' => 'files/'.$attachment->path,
                    ])->values()->all(),
                ])->values()->all(),
            ])->values()->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function invoices(User $user): array
    {
        return $user->invoices()
            ->with('plan')
            ->orderBy('id')
            ->get()
            ->map(fn (Invoice $invoice) => [
                'number' => $invoice->number,
                'plan' => $invoice->plan?->name,
                'status' => $invoice->status,
                'currency' => $invoice->currency,
                'interval' => $invoice->interval,
                'subtotal_cents' => $invoice->subtotal_cents,
                'discount_code' => $invoice->discount_code,
                'discount_cents' => $invoice->discount_cents,
                'tax_cents' => $invoice->tax_cents,
                'tax_percent' => $invoice->tax_percent,
                'amount_cents' => $invoice->amount_cents,
                'reference' => $invoice->reference,
                'notes' => $invoice->notes,
                'period_start' => $invoice->period_start?->toIso8601String(),
                'period_end' => $invoice->period_end?->toIso8601String(),
                'paid_at' => $invoice->paid_at?->toIso8601String(),
                'created_at' => $invoice->created_at?->toIso8601String(),
            ])->values()->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function activity(User $user): array
    {
        return ActivityLog::query()
            ->where('user_id', $user->id)
            ->orderBy('id')
            ->get()
            ->map(fn (ActivityLog $log) => [
                'action' => $log->action,
                'subject_type' => $log->subject_type,
                'subject_id' => $log->subject_id,
                'metadata' => $log->metadata,
                'ip' => $log->ip,
                'created_at' => $log->created_at?->toIso8601String(),
            ])->values()->all();
    }

    private function addFiles(ZipArchive $zip, User $user): void
    {
        $added = [];

        foreach ($user->sites()->orderBy('id')->get() as $site) {
            $disk = Storage::disk('public');

            foreach ($disk->allFiles('sites/'.$site->id) as $file) {
                $this->addFile($zip, $disk->path($file), 'files/'.$file, $added);
            }
        }

        foreach ($user->tickets()->with('attachments')->orderBy('id')->get() as $ticket) {
            $disk = Storage::disk('local');

            foreach ($ticket->attachments as $attachment) {
                $this->addFile($zip, $disk->path($attachment->path), 'files/'.$attachment->path, $added);
            }
        }
    }

    /**
     * @param  array<string, true>  $added
     */
    private function addFile(ZipArchive $zip, string $absolutePath, string $localPath, array &$added): void
    {
        if (isset($added[$localPath]) || ! is_file($absolutePath)) {
            return;
        }

        $zip->addFile($absolutePath, $localPath);
        $added[$localPath] = true;
    }

    /**
     * @param  array<string, mixed>|list<array<string, mixed>>  $data
     */
    private function addJson(ZipArchive $zip, string $name, array $data): void
    {
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        $zip->addFromString($name, $json);
    }
}

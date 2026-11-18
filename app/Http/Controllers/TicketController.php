<?php

namespace App\Http\Controllers;

use App\Models\Ticket;
use App\Models\TicketReply;
use App\Services\Sites\UserStorage;
use App\Services\Support\TicketAttachments;
use App\Services\Support\TicketNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TicketController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q'));
        $status = $this->statusFilter($request);
        $site = $request->query('site')
            ? $request->user()->sites()->where('uuid', $request->query('site'))->first()
            : null;

        $tickets = $request->user()->tickets()
            ->with('site')
            ->withCount('replies')
            ->when($search !== '', function ($query) use ($search) {
                $term = '%'.ltrim($search, '#').'%';

                $query->where(fn ($query) => $query
                    ->where('subject', 'like', $term)
                    ->orWhere('message', 'like', $term)
                    ->orWhere('ticket_number', 'like', $term));
            })
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($site, fn ($query) => $query->where('site_id', $site->id))
            ->orderByRaw('status = ?', [Ticket::STATUS_CLOSED])
            ->latest('updated_at')
            ->paginate(20)
            ->withQueryString();

        return view('support.index', [
            'tickets' => $tickets,
            'search' => $search,
            'status' => $status,
            'site' => $site,
            'sites' => $request->user()->sites()->orderBy('name')->get(),
        ]);
    }

    public function create(Request $request): View
    {
        $site = $request->query('site')
            ? $request->user()->sites()->where('uuid', $request->query('site'))->first()
            : null;

        return view('support.create', [
            'sites' => $request->user()->sites()->orderBy('name')->get(),
            'siteId' => $site?->id,
        ]);
    }

    public function store(Request $request, TicketAttachments $attachments, UserStorage $storage, TicketNotifier $notifier): RedirectResponse
    {
        $data = $this->validateMessage($request);

        if (! $storage->canOpenTicket($request->user())) {
            throw ValidationException::withMessages([
                'subject' => 'You have reached the open ticket limit for your plan. Close a ticket before opening another.',
            ]);
        }

        if (! $storage->canStoreTicketFiles($request->user(), $data['attachments'] ?? [])) {
            throw ValidationException::withMessages([
                'attachments' => 'This account has reached its ticket attachment storage limit.',
            ]);
        }

        $ticket = $request->user()->tickets()->create([
            'site_id' => $data['site_id'] ?? null,
            'subject' => trim($data['subject']),
            'message' => trim($data['message']),
            'status' => Ticket::STATUS_WAITING,
            'tenant_unread' => false,
            'admin_unread' => true,
        ]);

        $attachments->store($ticket, null, $data['attachments'] ?? [], $request->user());

        $notifier->opened($ticket, $request->user());

        return redirect()
            ->route('support.show', $ticket)
            ->with('status', 'Ticket opened. Our team will reply here.');
    }

    public function show(Ticket $ticket): View
    {
        $this->authorize('view', $ticket);

        if ($ticket->tenant_unread) {
            Ticket::query()->whereKey($ticket->id)->update(['tenant_unread' => false]);
        }

        $ticket->load(['site', 'replies.user', 'replies.attachments', 'attachments']);

        return view('support.show', [
            'ticket' => $ticket,
        ]);
    }

    public function reply(Request $request, Ticket $ticket, TicketAttachments $attachments, UserStorage $storage, TicketNotifier $notifier): RedirectResponse
    {
        $this->authorize('view', $ticket);

        if ($ticket->isClosed()) {
            return back()->withErrors(['message' => 'This ticket is closed. Ask an admin to reopen it before replying.']);
        }

        $data = $this->validateReply($request);

        if (! $storage->canStoreTicketFiles($request->user(), $data['attachments'] ?? [])) {
            throw ValidationException::withMessages([
                'attachments' => 'This account has reached its ticket attachment storage limit.',
            ]);
        }

        $reply = $ticket->replies()->create([
            'user_id' => $request->user()->id,
            'author_type' => TicketReply::AUTHOR_USER,
            'message' => trim((string) ($data['message'] ?? '')),
        ]);

        $ticket->update([
            'status' => Ticket::STATUS_WAITING,
            'tenant_unread' => false,
            'admin_unread' => true,
        ]);

        $attachments->store($ticket, $reply, $data['attachments'] ?? [], $request->user());

        $notifier->replied($ticket, $reply, $request->user());

        return back()->with('status', 'Reply sent.');
    }

    public function close(Ticket $ticket): RedirectResponse
    {
        $this->authorize('view', $ticket);

        $ticket->update([
            'status' => Ticket::STATUS_CLOSED,
            'tenant_unread' => false,
            'admin_unread' => false,
        ]);

        return back()->with('status', 'Ticket closed.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateMessage(Request $request): array
    {
        $data = $request->validate([
            'site_id' => [
                'nullable',
                'integer',
                Rule::exists('sites', 'id')->where('user_id', $request->user()->id),
            ],
            'subject' => ['required', 'string', 'max:255'],
            'message' => ['required', 'string', 'max:20000'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['file', 'mimes:jpg,jpeg,png,gif,webp,zip,rar', 'max:8192'],
        ], [
            'site_id.exists' => 'Choose one of your own websites.',
        ]);

        if (trim($data['subject']) === '') {
            throw ValidationException::withMessages(['subject' => 'Enter a subject.']);
        }

        if (trim($data['message']) === '') {
            throw ValidationException::withMessages(['message' => 'Describe the issue.']);
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function validateReply(Request $request): array
    {
        $data = $request->validate([
            'message' => ['nullable', 'string', 'max:20000'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['file', 'mimes:jpg,jpeg,png,gif,webp,zip,rar', 'max:8192'],
        ]);

        if (trim((string) ($data['message'] ?? '')) === '' && empty($data['attachments'])) {
            throw ValidationException::withMessages([
                'message' => 'Enter a reply or attach a file.',
            ]);
        }

        return $data;
    }

    private function statusFilter(Request $request): string
    {
        $status = (string) $request->query('status');

        return array_key_exists($status, Ticket::statuses()) ? $status : '';
    }
}

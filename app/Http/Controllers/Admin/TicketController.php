<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Ticket;
use App\Models\TicketReply;
use App\Services\Support\TicketAttachments;
use App\Services\Support\TicketNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TicketController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q'));
        $status = $this->statusFilter($request);

        $tickets = Ticket::query()
            ->with(['user', 'site'])
            ->withCount('replies')
            ->when($search !== '', function ($query) use ($search) {
                $term = '%'.ltrim($search, '#').'%';

                $query->where(fn ($query) => $query
                    ->where('subject', 'like', $term)
                    ->orWhere('message', 'like', $term)
                    ->orWhere('ticket_number', 'like', $term)
                    ->orWhereHas('user', fn ($user) => $user
                        ->where('name', 'like', $term)
                        ->orWhere('email', 'like', $term))
                    ->orWhereHas('site', fn ($site) => $site->where('name', 'like', $term)));
            })
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->orderByRaw('status = ?', [Ticket::STATUS_CLOSED])
            ->latest('updated_at')
            ->paginate(25)
            ->withQueryString();

        return view('admin.tickets.index', [
            'tickets' => $tickets,
            'search' => $search,
            'status' => $status,
        ]);
    }

    public function show(Ticket $ticket): View
    {
        $this->authorize('view', $ticket);

        if ($ticket->admin_unread) {
            Ticket::query()->whereKey($ticket->id)->update(['admin_unread' => false]);
        }

        $ticket->load(['user', 'site', 'replies.user', 'replies.attachments', 'attachments']);

        return view('admin.tickets.show', [
            'ticket' => $ticket,
        ]);
    }

    public function reply(Request $request, Ticket $ticket, TicketAttachments $attachments, TicketNotifier $notifier): RedirectResponse
    {
        $this->authorize('update', $ticket);

        if ($ticket->isClosed()) {
            return back()->withErrors(['message' => 'Reopen this ticket before replying.']);
        }

        $data = $this->validateReply($request);

        $reply = $ticket->replies()->create([
            'user_id' => $request->user()->id,
            'author_type' => TicketReply::AUTHOR_ADMIN,
            'message' => trim((string) ($data['message'] ?? '')),
        ]);

        $ticket->update([
            'status' => $request->boolean('in_progress')
                ? Ticket::STATUS_IN_PROGRESS
                : Ticket::STATUS_ANSWERED,
            'tenant_unread' => true,
            'admin_unread' => false,
        ]);

        $attachments->store($ticket, $reply, $data['attachments'] ?? [], $request->user());

        $notifier->replied($ticket, $reply, $request->user());

        return back()->with('status', 'Reply sent.');
    }

    public function status(Request $request, Ticket $ticket): RedirectResponse
    {
        $this->authorize('update', $ticket);

        $data = $request->validate([
            'status' => ['required', 'in:waiting,answered,in_progress,closed'],
        ]);

        $this->applyStatus($ticket, $data['status']);

        return back()->with('status', 'Ticket status updated.');
    }

    public function destroy(Ticket $ticket): RedirectResponse
    {
        $this->authorize('delete', $ticket);

        $ticket->delete();

        return redirect()
            ->route('admin.tickets.index')
            ->with('status', 'Ticket deleted.');
    }

    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:close,waiting,in_progress,delete'],
            'ids' => ['required', 'array'],
            'ids.*' => ['integer', 'exists:tickets,id'],
        ]);

        $tickets = Ticket::query()->whereIn('id', $data['ids'])->get();

        foreach ($tickets as $ticket) {
            if ($data['action'] === 'delete') {
                $this->authorize('delete', $ticket);
                $ticket->delete();

                continue;
            }

            $status = match ($data['action']) {
                'close' => Ticket::STATUS_CLOSED,
                'waiting' => Ticket::STATUS_WAITING,
                'in_progress' => Ticket::STATUS_IN_PROGRESS,
            };

            $this->applyStatus($ticket, $status);
        }

        return back()->with('status', $tickets->count().' ticket(s) updated.');
    }

    private function applyStatus(Ticket $ticket, string $status): void
    {
        $attributes = [
            'status' => $status,
            'admin_unread' => false,
        ];

        if ($status === Ticket::STATUS_CLOSED) {
            $attributes['tenant_unread'] = false;
        }

        $ticket->update($attributes);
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

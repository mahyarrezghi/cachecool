<?php

namespace App\Support;

use App\Mail\AdminNewSite;
use App\Mail\AdminNewUser;
use App\Mail\AdminSubscriptionExpired;
use App\Mail\ContactFormSubmission;
use App\Mail\DomainOrderCancelled;
use App\Mail\DomainOrderCompleted;
use App\Mail\InvoicePaid;
use App\Mail\InvoiceVoided;
use App\Mail\NewInvoiceRequested;
use App\Mail\PlanRenewalInvoice;
use App\Mail\SiteLive;
use App\Mail\SiteReady;
use App\Mail\SubscriptionExpired;
use App\Mail\SubscriptionPastDue;
use App\Mail\SubscriptionReminder;
use App\Mail\TicketAutoClosed;
use App\Mail\TicketOpened;
use App\Mail\TicketReplied;
use App\Mail\VerifyContactEmail;
use App\Models\DomainOrder;
use App\Models\FormSubmission;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\Site;
use App\Models\Subscription;
use App\Models\Ticket;
use App\Models\TicketReply;
use App\Models\User;

class EmailPreview
{
    public static function subject(string $key): string
    {
        return EmailTemplates::subject($key, self::replacements());
    }

    public static function render(string $key): string
    {
        return match ($key) {
            'site-ready' => (new SiteReady(self::site()))->render(),
            'site-live' => (new SiteLive(self::site(domain: 'www.jane-doe.test', verified: true)))->render(),
            'verify-contact-email' => (new VerifyContactEmail(self::site(), self::url('/sites/1/contact-email/verify')))->render(),
            'contact-form' => (new ContactFormSubmission(self::site(), self::submission()))->render(),
            'domain-order-completed' => (new DomainOrderCompleted(self::domainOrder(completed: true)))->render(),
            'domain-order-cancelled' => (new DomainOrderCancelled(self::domainOrder()))->render(),
            'invoice-paid' => (new InvoicePaid(self::invoice(number: 'INV-2026-0042', paid: true)))->render(),
            'invoice-voided' => (new InvoiceVoided(self::invoice(number: 'INV-2026-0042')))->render(),
            'subscription-reminder' => (new SubscriptionReminder(self::subscription(days: 7)))->render(),
            'plan-renewal-invoice' => (new PlanRenewalInvoice(self::invoice(number: 'INV-2026-0042')))->render(),
            'subscription-past-due' => (new SubscriptionPastDue(self::subscription(days: -1)))->render(),
            'subscription-expired' => (new SubscriptionExpired(self::subscription(days: -10)))->render(),
            'ticket-auto-closed' => (new TicketAutoClosed(self::ticket()))->render(),
            'ticket-replied' => (new TicketReplied(self::ticket(), self::ticketReply(), false, self::url('/support/123')))->render(),
            'admin-new-site' => (new AdminNewSite(self::site()))->render(),
            'admin-new-user' => (new AdminNewUser(self::user()))->render(),
            'admin-subscription-expired' => (new AdminSubscriptionExpired(self::subscription(days: -10)))->render(),
            'ticket-opened' => (new TicketOpened(self::ticket(), self::url('/admin/tickets/123')))->render(),
            'invoice-requested' => (new NewInvoiceRequested(self::invoice(number: 'INV-2026-0042')))->render(),
            'verify-account' => view('mail.verify-account', [
                'user' => self::user(),
                'url' => self::url('/verify-email/1/abc123'),
            ])->render(),
            'reset-password' => view('mail.reset-password', [
                'user' => self::user(),
                'url' => self::url('/reset-password/abc123?email=jane%40example.com'),
                'expires' => 60,
            ])->render(),
            default => '',
        };
    }

    private static function user(): User
    {
        $user = new User([
            'name' => 'Jane Doe',
            'email' => 'jane@example.com',
            'role' => 'client',
        ]);
        $user->created_at = now()->subDay();

        return $user;
    }

    private static function site(string $domain = '', bool $verified = false): Site
    {
        $site = new Site([
            'name' => 'Jane Doe Studio',
            'slug' => 'jane-doe-studio',
            'template_slug' => 'northwind',
            'custom_domain' => $domain ?: null,
        ]);
        $site->uuid = '00000000-0000-4000-8000-000000000001';
        $site->domain_verified_at = $verified ? now() : null;
        $site->created_at = now()->subDay();

        $site->setRelation('user', self::user());

        return $site;
    }

    private static function plan(): Plan
    {
        return new Plan([
            'name' => 'Studio',
            'price_cents' => 1900,
            'currency' => 'EUR',
        ]);
    }

    private static function subscription(int $days): Subscription
    {
        $subscription = new Subscription([
            'status' => 'active',
            'interval' => 'month',
            'starts_at' => now()->subMonth(),
            'ends_at' => now()->addDays($days),
        ]);

        $subscription->setRelation('user', self::user());
        $subscription->setRelation('plan', self::plan());

        return $subscription;
    }

    private static function invoice(string $number, bool $paid = false): Invoice
    {
        $invoice = new Invoice([
            'uuid' => '00000000-0000-4000-8000-000000000002',
            'number' => $number,
            'amount_cents' => 1900,
            'subtotal_cents' => 1900,
            'tax_cents' => 0,
            'tax_percent' => 0,
            'currency' => 'EUR',
            'interval' => 'month',
            'status' => $paid ? 'paid' : 'pending',
            'period_start' => now(),
            'period_end' => now()->addMonth(),
            'paid_at' => $paid ? now() : null,
            'reference' => $paid ? 'PMT-1042' : null,
        ]);
        $invoice->created_at = now()->subDay();

        $invoice->setRelation('user', self::user());
        $invoice->setRelation('plan', self::plan());

        return $invoice;
    }

    private static function domainOrder(bool $completed = false): DomainOrder
    {
        $order = new DomainOrder([
            'uuid' => '00000000-0000-4000-8000-000000000003',
            'number' => 'DOM-2026-0007',
            'domain' => 'jane-doe.test',
            'status' => $completed ? DomainOrder::STATUS_COMPLETED : DomainOrder::STATUS_CANCELLED,
            'price_cents' => 1950,
            'cost_cents' => 1500,
            'currency' => 'EUR',
            'period_start' => $completed ? now() : null,
            'period_end' => $completed ? now()->addYear() : null,
            'completed_at' => $completed ? now() : null,
        ]);

        $order->setRelation('user', self::user());
        $order->setRelation('site', self::site());

        return $order;
    }

    private static function ticket(): Ticket
    {
        $ticket = new Ticket([
            'ticket_number' => '12345678',
            'subject' => 'Help with my contact form',
            'message' => 'Hi there, the contact form on my website is not sending messages. Can you take a look?',
            'status' => Ticket::STATUS_WAITING,
        ]);
        $ticket->id = 123;
        $ticket->created_at = now()->subHours(3);

        $ticket->setRelation('user', self::user());
        $ticket->setRelation('site', self::site());

        return $ticket;
    }

    private static function ticketReply(): TicketReply
    {
        $reply = new TicketReply([
            'author_type' => TicketReply::AUTHOR_ADMIN,
            'message' => 'Thanks for reporting this. I have checked your contact settings and sent a test message — please try again now.',
        ]);
        $reply->created_at = now()->subHour();

        $support = new User([
            'name' => 'Alex Support',
            'email' => 'support@example.com',
            'role' => 'admin',
        ]);

        $reply->setRelation('user', $support);

        return $reply;
    }

    private static function submission(): FormSubmission
    {
        $submission = new FormSubmission([
            'page_path' => '/contact',
            'data' => [
                'name' => 'Sam Visitor',
                'email' => 'sam@example.com',
                'message' => 'I would love a quote for a new website.',
            ],
        ]);
        $submission->created_at = now()->subHours(2);

        $submission->setRelation('site', self::site());

        return $submission;
    }

    /**
     * @return array<string, string|int>
     */
    private static function replacements(): array
    {
        return [
            'site_name' => 'Jane Doe Studio',
            'site_slug' => 'jane-doe-studio',
            'site_url' => self::url('/'),
            'owner_name' => 'Jane Doe',
            'owner_email' => 'jane@example.com',
            'user_name' => 'Jane Doe',
            'user_email' => 'jane@example.com',
            'role' => 'Client',
            'registered' => now()->subDay()->format('M j, Y H:i'),
            'domain' => 'jane-doe.test',
            'order_number' => 'DOM-2026-0007',
            'period_end' => now()->addYear()->format('M j, Y'),
            'price' => '€19.50',
            'invoice_number' => 'INV-2026-0042',
            'invoice_description' => 'Studio plan',
            'amount' => '€19.00',
            'customer_name' => 'Jane Doe',
            'plan' => 'Studio',
            'date' => now()->addWeek()->format('M j, Y'),
            'ticket_number' => '#12345678',
            'ticket_subject' => 'Help with my contact form',
            'author' => 'Alex Support',
            'page_path' => '/contact',
            'expires' => 60,
        ];
    }

    private static function url(string $path): string
    {
        return Site::urlFor(Site::appHost()).$path;
    }
}

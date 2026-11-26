<?php

namespace App\Support;

use Closure;

class EmailTemplates
{
    /**
     * @var array<string, array<string, string>>
     */
    private static array $overrides = [];

    /**
     * @return array<string, array{label: string, group: string, description: string, placeholders: list<string>, fields: array<string, array{label: string, default: string}>}>
     */
    public static function all(): array
    {
        return [
            'site-ready' => [
                'label' => 'Website ready',
                'group' => 'Customer emails',
                'description' => 'Sent to a customer when their new website is ready.',
                'placeholders' => [':site_name', ':site_url'],
                'fields' => [
                    'subject' => ['label' => 'Subject', 'default' => 'Your website :site_name is ready'],
                    'heading' => ['label' => 'Heading', 'default' => 'Your website is ready'],
                    'body' => ['label' => 'Body', 'default' => 'Your website is live at :site_url. You can keep editing its pages from your dashboard at any time.'],
                    'button' => ['label' => 'Button label', 'default' => 'Visit your website'],
                ],
            ],
            'site-live' => [
                'label' => 'Custom domain live',
                'group' => 'Customer emails',
                'description' => 'Sent when a custom domain starts serving with a valid certificate.',
                'placeholders' => [':site_name', ':domain', ':site_url'],
                'fields' => [
                    'subject' => ['label' => 'Subject', 'default' => ':domain is live'],
                    'heading' => ['label' => 'Heading', 'default' => 'Your custom domain is live'],
                    'body' => ['label' => 'Body', 'default' => ':domain is now serving your website with a valid TLS certificate. Visitors can reach you at :site_url.'],
                    'button' => ['label' => 'Button label', 'default' => 'Visit your website'],
                ],
            ],
            'verify-contact-email' => [
                'label' => 'Verify contact email',
                'group' => 'Customer emails',
                'description' => 'Sent to a website contact address to confirm it before contact form messages are forwarded.',
                'placeholders' => [':site_name'],
                'fields' => [
                    'subject' => ['label' => 'Subject', 'default' => 'Verify the contact email for :site_name'],
                    'heading' => ['label' => 'Heading', 'default' => 'Verify your contact email'],
                    'body' => ['label' => 'Body', 'default' => 'Confirm that this address should receive contact form messages from the :site_name website.'],
                    'button' => ['label' => 'Button label', 'default' => 'Verify email address'],
                    'footer' => ['label' => 'Footer note', 'default' => 'This link expires in 7 days. If you did not request this, you can ignore this message.'],
                ],
            ],
            'contact-form' => [
                'label' => 'Contact form submission',
                'group' => 'Customer emails',
                'description' => 'Sent to a website owner when a visitor submits a contact form.',
                'placeholders' => [':site_name', ':site_url', ':date', ':page_path'],
                'fields' => [
                    'subject' => ['label' => 'Subject', 'default' => 'New message from :site_name website'],
                    'heading' => ['label' => 'Heading', 'default' => 'New form submission'],
                    'footer' => ['label' => 'Footer note', 'default' => 'Sent from :site_url'],
                ],
            ],
            'domain-order-completed' => [
                'label' => 'Domain order completed',
                'group' => 'Customer emails',
                'description' => 'Sent when a domain registration or renewal is completed.',
                'placeholders' => [':domain', ':order_number', ':site_name', ':period_end', ':price'],
                'fields' => [
                    'subject' => ['label' => 'Subject (registration)', 'default' => 'Registered: :domain'],
                    'subject_renewal' => ['label' => 'Subject (renewal)', 'default' => 'Renewed: :domain'],
                    'heading' => ['label' => 'Heading (registration)', 'default' => 'Domain registered'],
                    'heading_renewal' => ['label' => 'Heading (renewal)', 'default' => 'Domain renewed'],
                    'button' => ['label' => 'Button label', 'default' => 'Manage your website'],
                ],
            ],
            'domain-order-cancelled' => [
                'label' => 'Domain order cancelled',
                'group' => 'Customer emails',
                'description' => 'Sent when a domain order is cancelled.',
                'placeholders' => [':domain', ':order_number'],
                'fields' => [
                    'subject' => ['label' => 'Subject', 'default' => 'Domain order cancelled: :domain'],
                    'heading' => ['label' => 'Heading', 'default' => 'Domain order cancelled'],
                    'body' => ['label' => 'Body', 'default' => 'Order :order_number has been cancelled. Any pending invoice for it was voided, so there is nothing left to pay.'],
                    'button' => ['label' => 'Button label', 'default' => 'Go to your websites'],
                ],
            ],
            'invoice-paid' => [
                'label' => 'Invoice paid',
                'group' => 'Customer emails',
                'description' => 'Sent to a customer when an invoice is marked paid.',
                'placeholders' => [':invoice_number', ':amount', ':customer_name'],
                'fields' => [
                    'subject' => ['label' => 'Subject', 'default' => 'Payment received for :invoice_number'],
                    'heading' => ['label' => 'Heading', 'default' => 'Payment received'],
                    'intro' => ['label' => 'Intro text', 'default' => 'Thanks — your payment has been received.'],
                    'button' => ['label' => 'Button label', 'default' => 'View your invoice'],
                ],
            ],
            'invoice-voided' => [
                'label' => 'Invoice cancelled',
                'group' => 'Customer emails',
                'description' => 'Sent to a customer when an invoice is voided.',
                'placeholders' => [':invoice_number', ':invoice_description', ':amount'],
                'fields' => [
                    'subject' => ['label' => 'Subject', 'default' => 'Invoice :invoice_number was cancelled'],
                    'heading' => ['label' => 'Heading', 'default' => 'Invoice cancelled'],
                    'body' => ['label' => 'Body', 'default' => 'Your invoice for :invoice_description (:amount) has been voided. There is nothing left to pay for it.'],
                    'button' => ['label' => 'Button label', 'default' => 'Go to billing'],
                ],
            ],
            'subscription-reminder' => [
                'label' => 'Plan renewal reminder',
                'group' => 'Customer emails',
                'description' => 'Sent before a subscription renews.',
                'placeholders' => [':plan', ':date'],
                'fields' => [
                    'subject' => ['label' => 'Subject', 'default' => 'Your :plan plan renews soon'],
                    'heading' => ['label' => 'Heading', 'default' => 'Your plan renews soon'],
                    'body' => ['label' => 'Body', 'default' => 'Your :plan plan ends on :date. Renew to keep extra websites and custom domains online.'],
                    'button' => ['label' => 'Button label', 'default' => 'Review your plan'],
                ],
            ],
            'plan-renewal-invoice' => [
                'label' => 'Plan renewal invoice',
                'group' => 'Customer emails',
                'description' => 'Sent when an automatic renewal invoice is created for a plan.',
                'placeholders' => [':plan', ':invoice_number', ':amount', ':date'],
                'fields' => [
                    'subject' => ['label' => 'Subject', 'default' => 'Your :plan renewal invoice is ready'],
                    'heading' => ['label' => 'Heading', 'default' => 'Your renewal invoice is ready'],
                    'body' => ['label' => 'Body', 'default' => 'Your :plan plan continues on :date. Invoice :invoice_number for :amount is ready to pay.'],
                    'button' => ['label' => 'Button label', 'default' => 'Pay invoice'],
                ],
            ],
            'subscription-past-due' => [
                'label' => 'Plan past due',
                'group' => 'Customer emails',
                'description' => 'Sent when a subscription enters its grace period.',
                'placeholders' => [':plan', ':date'],
                'fields' => [
                    'subject' => ['label' => 'Subject', 'default' => 'Your :plan plan payment is past due'],
                    'heading' => ['label' => 'Heading', 'default' => 'Payment past due'],
                    'body' => ['label' => 'Body', 'default' => 'Your plan ended on :date and is now past due. Renew before the grace period ends to keep your website online.'],
                    'button' => ['label' => 'Button label', 'default' => 'Renew your plan'],
                ],
            ],
            'subscription-expired' => [
                'label' => 'Plan expired',
                'group' => 'Customer emails',
                'description' => 'Sent when a subscription expires.',
                'placeholders' => [':plan', ':date'],
                'fields' => [
                    'subject' => ['label' => 'Subject', 'default' => 'Your plan has expired'],
                    'heading' => ['label' => 'Heading', 'default' => 'Your plan has expired'],
                    'body' => ['label' => 'Body', 'default' => 'Your :plan plan ended on :date. Your account is now on the limits of the free plan: websites beyond that limit and custom domains stop serving until you renew. Your content is safe.'],
                    'button' => ['label' => 'Button label', 'default' => 'Renew your plan'],
                ],
            ],
            'ticket-auto-closed' => [
                'label' => 'Ticket auto-closed',
                'group' => 'Customer emails',
                'description' => 'Sent when an answered ticket is closed automatically.',
                'placeholders' => [':ticket_number', ':ticket_subject'],
                'fields' => [
                    'subject' => ['label' => 'Subject', 'default' => 'Ticket :ticket_number was closed'],
                    'heading' => ['label' => 'Heading', 'default' => 'Your ticket was closed'],
                    'body' => ['label' => 'Body', 'default' => 'This ticket was closed automatically after a period of inactivity. If you still need help, open a new ticket and we will pick it up.'],
                    'button' => ['label' => 'Button label', 'default' => 'View the ticket'],
                ],
            ],
            'ticket-replied' => [
                'label' => 'Ticket reply',
                'group' => 'Customer emails',
                'description' => 'Sent when support replies to a ticket, and to admins when a customer replies.',
                'placeholders' => [':ticket_number', ':ticket_subject', ':author', ':date'],
                'fields' => [
                    'subject' => ['label' => 'Subject (customer)', 'default' => 'Support replied to ticket :ticket_number'],
                    'subject_admin' => ['label' => 'Subject (admin)', 'default' => 'New reply on ticket :ticket_number'],
                    'heading' => ['label' => 'Heading (customer)', 'default' => 'Support replied to your ticket'],
                    'heading_admin' => ['label' => 'Heading (admin)', 'default' => 'New customer reply'],
                    'empty_body' => ['label' => 'Text for replies without a message', 'default' => 'A file was attached to this reply.'],
                    'button' => ['label' => 'Button label (customer)', 'default' => 'View the ticket'],
                    'button_admin' => ['label' => 'Button label (admin)', 'default' => 'Open the ticket in the admin area'],
                ],
            ],
            'admin-new-site' => [
                'label' => 'New website (admin)',
                'group' => 'Admin notifications',
                'description' => 'Sent to admins when a customer creates a website.',
                'placeholders' => [':site_name', ':site_slug', ':owner_name', ':owner_email'],
                'fields' => [
                    'subject' => ['label' => 'Subject', 'default' => 'New website: :site_name'],
                    'heading' => ['label' => 'Heading', 'default' => 'New website'],
                    'button' => ['label' => 'Button label', 'default' => 'Open websites in the admin area'],
                ],
            ],
            'admin-new-user' => [
                'label' => 'New account (admin)',
                'group' => 'Admin notifications',
                'description' => 'Sent to admins when someone registers.',
                'placeholders' => [':user_name', ':user_email', ':role', ':registered'],
                'fields' => [
                    'subject' => ['label' => 'Subject', 'default' => 'New account: :user_name'],
                    'heading' => ['label' => 'Heading', 'default' => 'New account'],
                    'body' => ['label' => 'Body', 'default' => ':user_name (:user_email) just registered.'],
                    'button' => ['label' => 'Button label', 'default' => 'Open users in the admin area'],
                ],
            ],
            'admin-subscription-expired' => [
                'label' => 'Plan expired (admin)',
                'group' => 'Admin notifications',
                'description' => 'Sent to admins when a customer subscription expires.',
                'placeholders' => [':user_name', ':user_email', ':plan', ':date'],
                'fields' => [
                    'subject' => ['label' => 'Subject', 'default' => 'Plan expired: :user_name'],
                    'heading' => ['label' => 'Heading', 'default' => 'Plan expired'],
                    'button' => ['label' => 'Button label', 'default' => 'Open billing in the admin area'],
                ],
            ],
            'ticket-opened' => [
                'label' => 'New ticket (admin)',
                'group' => 'Admin notifications',
                'description' => 'Sent to admins when a customer opens a support ticket.',
                'placeholders' => [':ticket_number', ':ticket_subject', ':customer_name', ':site_name', ':date'],
                'fields' => [
                    'subject' => ['label' => 'Subject', 'default' => 'New support ticket :ticket_number: :ticket_subject'],
                    'heading' => ['label' => 'Heading', 'default' => 'New support ticket'],
                    'button' => ['label' => 'Button label', 'default' => 'Open the ticket in the admin area'],
                ],
            ],
            'invoice-requested' => [
                'label' => 'New plan request (admin)',
                'group' => 'Admin notifications',
                'description' => 'Sent to admins when a customer requests a plan upgrade.',
                'placeholders' => [':user_name', ':user_email', ':invoice_number', ':invoice_description', ':amount'],
                'fields' => [
                    'subject' => ['label' => 'Subject', 'default' => 'New plan request from :user_name'],
                    'heading' => ['label' => 'Heading', 'default' => 'New plan request'],
                    'intro' => ['label' => 'Intro text', 'default' => ':user_name (:user_email) requested :invoice_description.'],
                    'footer' => ['label' => 'Footer note', 'default' => 'Mark it paid in the admin area after the payment arrives.'],
                ],
            ],
            'verify-account' => [
                'label' => 'Verify account email',
                'group' => 'Account emails',
                'description' => 'Sent to a new account to verify its email address.',
                'placeholders' => [':user_name'],
                'fields' => [
                    'subject' => ['label' => 'Subject', 'default' => 'Verify your email address'],
                    'heading' => ['label' => 'Heading', 'default' => 'Verify your email address'],
                    'body' => ['label' => 'Body', 'default' => 'Please click the button below to verify your email address.'],
                    'button' => ['label' => 'Button label', 'default' => 'Verify Email Address'],
                    'footer' => ['label' => 'Footer note', 'default' => 'If you did not create an account, no further action is required.'],
                ],
            ],
            'reset-password' => [
                'label' => 'Password reset',
                'group' => 'Account emails',
                'description' => 'Sent when someone requests a password reset.',
                'placeholders' => [':user_name', ':expires'],
                'fields' => [
                    'subject' => ['label' => 'Subject', 'default' => 'Reset your password'],
                    'heading' => ['label' => 'Heading', 'default' => 'Reset your password'],
                    'body' => ['label' => 'Body', 'default' => 'You are receiving this email because we received a password reset request for your account.'],
                    'button' => ['label' => 'Button label', 'default' => 'Reset Password'],
                    'footer' => ['label' => 'Footer note', 'default' => 'This password reset link will expire in :expires minutes. If you did not request a password reset, no further action is required.'],
                ],
            ],
        ];
    }

    /**
     * @return array{label: string, group: string, description: string, placeholders: list<string>, fields: array<string, array{label: string, default: string}>}|null
     */
    public static function find(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }

    /**
     * @return array<string, array{label: string, default: string}>
     */
    public static function fields(string $key): array
    {
        return self::find($key)['fields'] ?? [];
    }

    /**
     * Current values including placeholders, ready for the admin editor.
     *
     * @return array<string, string>
     */
    public static function values(string $key): array
    {
        $values = [];

        foreach (array_keys(self::fields($key)) as $field) {
            $values[$field] = self::text($key, $field);
        }

        return $values;
    }

    /**
     * @param  array<string, string|int|null>  $replacements
     */
    public static function text(string $key, string $field, array $replacements = []): string
    {
        $default = (string) (self::fields($key)[$field]['default'] ?? '');
        $override = self::$overrides[$key][$field] ?? null;
        $value = $override ?? Settings::get(self::settingKey($key, $field)) ?? $default;

        return strtr((string) $value, self::normalizeReplacements($replacements));
    }

    /**
     * Escaped, line-break preserving text for email paragraphs.
     *
     * @param  array<string, string|int|null>  $replacements
     */
    public static function html(string $key, string $field, array $replacements = []): string
    {
        return nl2br(e(self::text($key, $field, $replacements)));
    }

    /**
     * @param  array<string, string|int|null>  $replacements
     */
    public static function subject(string $key, array $replacements = [], string $field = 'subject'): string
    {
        return self::text($key, $field, $replacements);
    }

    /**
     * @param  array<string, string|null>  $values
     */
    public static function update(string $key, array $values): void
    {
        foreach (array_keys(self::fields($key)) as $field) {
            if (! array_key_exists($field, $values)) {
                continue;
            }

            $value = trim((string) $values[$field]);

            Settings::set(self::settingKey($key, $field), $value === '' ? null : $value);
        }
    }

    public static function reset(string $key): void
    {
        foreach (array_keys(self::fields($key)) as $field) {
            Settings::set(self::settingKey($key, $field), null);
        }
    }

    /**
     * Apply unsaved editor values while rendering a preview.
     *
     * @param  array<string, string|null>  $values
     */
    public static function withOverrides(string $key, array $values, Closure $callback): mixed
    {
        $previous = self::$overrides[$key] ?? null;
        self::$overrides[$key] = array_filter(
            array_intersect_key($values, self::fields($key)),
            fn ($value): bool => $value !== null && $value !== '',
        );

        try {
            return $callback();
        } finally {
            if ($previous === null) {
                unset(self::$overrides[$key]);
            } else {
                self::$overrides[$key] = $previous;
            }
        }
    }

    private static function settingKey(string $key, string $field): string
    {
        return 'email.'.$key.'.'.$field;
    }

    /**
     * @param  array<string, string|int|null>  $replacements
     * @return array<string, string>
     */
    private static function normalizeReplacements(array $replacements): array
    {
        $normalized = [];

        foreach ($replacements as $token => $value) {
            $normalized[str_starts_with($token, ':') ? $token : ':'.$token] = (string) $value;
        }

        return $normalized;
    }
}

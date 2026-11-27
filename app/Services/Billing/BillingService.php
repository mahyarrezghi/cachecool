<?php

namespace App\Services\Billing;

use App\Mail\InvoicePaid;
use App\Mail\InvoiceVoided;
use App\Mail\NewInvoiceRequested;
use App\Mail\PlanRenewalInvoice;
use App\Models\DiscountCode;
use App\Models\DiscountRedemption;
use App\Models\DomainOrder;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Sites\StaticPageCache;
use App\Services\Support\MailNotifier;
use App\Support\Settings;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class BillingService
{
    public function __construct(
        private PlanAccess $access,
        private StaticPageCache $staticCache,
        private MailNotifier $notifier,
    ) {}

    public function startFree(User $user): ?Subscription
    {
        $plan = $this->access->defaultPlan();

        if (! $plan) {
            return null;
        }

        return Subscription::firstOrCreate(
            ['user_id' => $user->id],
            [
                'plan_id' => $plan->id,
                'status' => 'active',
                'starts_at' => now(),
                'ends_at' => null,
            ]
        );
    }

    public function requestUpgrade(User $user, Plan $plan, string $interval = 'month'): ?Invoice
    {
        if ($plan->isFree()) {
            $this->downgradeToFree($user);

            return null;
        }

        $invoice = DB::transaction(function () use ($user, $plan, $interval) {
            User::query()->lockForUpdate()->find($user->id);

            $existing = Invoice::query()
                ->where('user_id', $user->id)
                ->where('plan_id', $plan->id)
                ->where('status', 'pending')
                ->latest()
                ->first();

            if ($existing) {
                $subtotal = $plan->priceFor($interval);

                $existing->loadMissing('discountCode');
                $code = $existing->discountCode;
                $discount = $code ? $code->discountFor($subtotal) : 0;

                [$subtotal, $discount, $tax, $total, $rate] = $this->amountsFor($subtotal, $discount);

                $existing->update([
                    'interval' => $interval,
                    'subtotal_cents' => $subtotal,
                    'discount_code_id' => $code ? $code->id : null,
                    'discount_code' => $code ? $code->code : null,
                    'discount_cents' => $discount,
                    'tax_cents' => $tax,
                    'tax_percent' => $rate,
                    'amount_cents' => $total,
                    'period_end' => $existing->period_start
                        ? $this->addInterval($existing->period_start, $interval)
                        : null,
                ]);

                return $existing;
            }

            $start = $this->periodStart($user, $plan);

            return $this->createInvoice($user, $plan, 'pending', $start, $this->addInterval($start, $interval), null, null, null, $interval);
        });

        if ($invoice->wasRecentlyCreated) {
            $this->notifyAdmins($invoice);

            foreach ($this->pendingRenewalInvoices($user, $invoice->id) as $renewal) {
                $this->void($renewal);
            }
        }

        return $invoice;
    }

    public function ensureRenewalInvoice(Subscription $subscription, ?int $leadDays = null): ?Invoice
    {
        $leadDays ??= $this->access->renewalLeadDays();

        if ($subscription->interval === 'month') {
            $leadDays = min($leadDays, 25);
        }

        $invoice = DB::transaction(function () use ($subscription, $leadDays) {
            $locked = Subscription::query()
                ->with(['user', 'plan'])
                ->lockForUpdate()
                ->find($subscription->id);

            if (! $locked || ! $locked->user || ! $locked->plan || $locked->plan->isFree()) {
                return null;
            }

            if ($locked->status !== 'active' || $locked->cancel_at_period_end) {
                return null;
            }

            if (! $locked->ends_at || $locked->ends_at->isPast()) {
                return null;
            }

            if (now()->lt($locked->ends_at->copy()->subDays($leadDays))) {
                return null;
            }

            $periodStart = $locked->ends_at->copy();

            $hasPendingInvoice = Invoice::query()
                ->where('user_id', $locked->user_id)
                ->whereNotNull('plan_id')
                ->where('status', 'pending')
                ->exists();

            if ($hasPendingInvoice) {
                return null;
            }

            $alreadyInvoiced = Invoice::query()
                ->where('subscription_id', $locked->id)
                ->where('period_start', $periodStart)
                ->whereIn('status', ['pending', 'paid'])
                ->exists();

            if ($alreadyInvoiced) {
                return null;
            }

            $interval = $locked->interval ?? 'month';

            return $this->createInvoice(
                $locked->user,
                $locked->plan,
                'pending',
                $periodStart,
                $this->addInterval($periodStart, $interval),
                null,
                null,
                null,
                $interval,
                $locked->id,
                ['type' => 'plan_renewal'],
            );
        });

        if (! $invoice) {
            return null;
        }

        $this->sendRenewalInvoice($invoice);
        $this->notifyAdmins($invoice);

        return $invoice;
    }

    public function recordPayment(
        User $user,
        Plan $plan,
        ?int $amountCents = null,
        ?string $reference = null,
        ?CarbonInterface $periodStart = null,
        ?CarbonInterface $periodEnd = null,
        ?string $notes = null,
        string $interval = 'month',
    ): Invoice {
        $start = $periodStart?->copy() ?? $this->periodStart($user, $plan);
        $end = $plan->isFree() ? null : ($periodEnd?->copy() ?? $this->addInterval($start, $interval));

        $invoice = DB::transaction(function () use ($user, $plan, $start, $end, $amountCents, $reference, $notes, $interval) {
            $invoice = $this->createInvoice($user, $plan, 'paid', $start, $end, $amountCents, $reference, $notes, $interval);
            $this->activate($user, $plan, $invoice, $start, $end, $interval);

            return $invoice;
        });

        $this->sendPaidReceipt($invoice->refresh());

        return $invoice->refresh();
    }

    public function markPaid(Invoice $invoice, ?string $reference = null, ?string $method = null): bool
    {
        $paid = DB::transaction(function () use ($invoice, $reference, $method) {
            $invoice = Invoice::query()->lockForUpdate()->find($invoice->id);

            if (! $invoice || $invoice->status !== 'pending') {
                return false;
            }

            if ($reference !== null && $reference !== '') {
                $invoice->reference = $reference;
            }

            if ($method !== null && $method !== '') {
                $invoice->method = $method;
            }

            $this->snapshotBillingDetails($invoice);

            if ($invoice->isDomainOrder()) {
                $invoice->forceFill([
                    'status' => 'paid',
                    'paid_at' => now(),
                ])->save();

                $invoice->domainOrder?->markPaid();

                return true;
            }

            $start = $invoice->period_start;
            $end = $invoice->period_end;
            $interval = $invoice->interval ?? 'month';

            if (! $end || $end->isPast()) {
                $start = null;
                $end = null;
            }

            $this->activate($invoice->user, $invoice->plan, $invoice, $start, $end, $interval);

            return true;
        });

        if ($paid) {
            $this->sendPaidReceipt($invoice->refresh());
        }

        return $paid;
    }

    public function applyDiscount(Invoice $invoice, string $code, User $user): Invoice
    {
        $invoice = DB::transaction(function () use ($invoice, $code, $user) {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);

            if (! $invoice->isPending()) {
                throw ValidationException::withMessages(['code' => 'This invoice is no longer awaiting payment.']);
            }

            if ($invoice->isDomainOrder() || $invoice->plan_id === null) {
                throw ValidationException::withMessages(['code' => 'Discount codes apply to plan invoices only.']);
            }

            $discountCode = DiscountCode::query()
                ->where('code', DiscountCode::normalize($code))
                ->lockForUpdate()
                ->first();

            if (! $discountCode || ! $discountCode->is_active) {
                throw ValidationException::withMessages(['code' => 'That discount code is not valid.']);
            }

            if ($discountCode->starts_at && $discountCode->starts_at->isFuture()) {
                throw ValidationException::withMessages(['code' => 'This discount code is not active yet.']);
            }

            if ($discountCode->expires_at && $discountCode->expires_at->isPast()) {
                throw ValidationException::withMessages(['code' => 'This discount code has expired.']);
            }

            if ($discountCode->once_per_user && $this->hasUsedDiscount($discountCode, $user, $invoice)) {
                throw ValidationException::withMessages(['code' => 'You have already used this discount code.']);
            }

            if ($discountCode->isFixed()
                && $discountCode->currency
                && strtoupper($discountCode->currency) !== strtoupper($invoice->currency)) {
                throw ValidationException::withMessages(['code' => 'This discount code is not available for this currency.']);
            }

            $subtotal = (int) ($invoice->subtotal_cents ?? $invoice->amount_cents);
            [$subtotal, $discount, $tax, $total, $rate] = $this->amountsFor($subtotal, $discountCode->discountFor($subtotal));

            $invoice->forceFill([
                'subtotal_cents' => $subtotal,
                'discount_code_id' => $discountCode->id,
                'discount_code' => $discountCode->code,
                'discount_cents' => $discount,
                'tax_cents' => $tax,
                'tax_percent' => $rate,
                'amount_cents' => $total,
            ])->save();

            // Reserve the use now. The code row is locked, so concurrent
            // applies serialize and the limit cannot be exceeded later at
            // payment time. The reservation is released on remove/void.
            DiscountRedemption::query()->updateOrCreate(
                ['invoice_id' => $invoice->id],
                [
                    'discount_code_id' => $discountCode->id,
                    'user_id' => $user->id,
                    'amount_cents' => $discount,
                ]
            );

            if ($discountCode->max_redemptions !== null
                && $discountCode->redemptions()->count() > $discountCode->max_redemptions) {
                throw ValidationException::withMessages(['code' => 'This discount code has reached its redemption limit.']);
            }

            return $invoice;
        });

        if ($invoice->isPending() && $invoice->amount_cents === 0) {
            $this->markPaid($invoice, 'DISCOUNT-'.$invoice->number, 'discount');
        }

        return $invoice->refresh();
    }

    public function removeDiscount(Invoice $invoice): Invoice
    {
        if (! $invoice->isPending()) {
            throw ValidationException::withMessages(['code' => 'This invoice is no longer awaiting payment.']);
        }

        if (! $invoice->hasDiscount()) {
            return $invoice;
        }

        $subtotal = (int) ($invoice->subtotal_cents ?? $invoice->amount_cents);
        [$subtotal, $discount, $tax, $total, $rate] = $this->amountsFor($subtotal);

        $invoice->forceFill([
            'subtotal_cents' => $subtotal,
            'discount_code_id' => null,
            'discount_code' => null,
            'discount_cents' => $discount,
            'tax_cents' => $tax,
            'tax_percent' => $rate,
            'amount_cents' => $total,
        ])->save();

        DiscountRedemption::query()->where('invoice_id', $invoice->id)->delete();

        return $invoice->refresh();
    }

    public function createDomainInvoice(DomainOrder $order): Invoice
    {
        return DB::transaction(function () use ($order) {
            [$subtotal, $discount, $tax, $total, $rate] = $this->amountsFor($order->price_cents);

            $invoice = Invoice::create([
                'user_id' => $order->user_id,
                'plan_id' => null,
                'subtotal_cents' => $subtotal,
                'discount_cents' => $discount,
                'tax_cents' => $tax,
                'tax_percent' => $rate,
                'amount_cents' => $total,
                'currency' => $order->currency,
                'interval' => 'one_time',
                'status' => 'pending',
                'period_start' => $order->period_start,
                'period_end' => $order->period_end,
                'meta' => [
                    'type' => 'domain',
                    'renewal' => $order->isRenewal(),
                    'domain' => $order->domain,
                    'domain_order_id' => $order->id,
                ],
            ]);

            $invoice->forceFill([
                'number' => 'INV-'.now()->format('Y').'-'.str_pad((string) $invoice->id, 4, '0', STR_PAD_LEFT),
            ])->save();

            $order->forceFill(['invoice_id' => $invoice->id])->save();

            return $invoice;
        });
    }

    public function void(Invoice $invoice): bool
    {
        $voided = DB::transaction(function () use ($invoice) {
            $voided = Invoice::query()
                ->whereKey($invoice->id)
                ->where('status', 'pending')
                ->update(['status' => 'void']) === 1;

            if ($voided) {
                DiscountRedemption::query()->where('invoice_id', $invoice->id)->delete();
            }

            return $voided;
        });

        if ($voided) {
            if ($invoice->isDomainOrder()) {
                $invoice->domainOrder?->markCancelled();
            } elseif ($invoice->user) {
                $this->notifier->to($invoice->user->email, new InvoiceVoided($invoice));
            }
        }

        return $voided;
    }

    public function cancel(User $user): void
    {
        $subscription = $this->access->subscription($user);

        if (! $subscription || ! $subscription->ends_at) {
            return;
        }

        $subscription->update(['cancel_at_period_end' => true]);

        foreach ($this->pendingRenewalInvoices($user, null, $subscription->id) as $invoice) {
            $this->void($invoice);
        }
    }

    public function resume(User $user): void
    {
        $this->access->subscription($user)?->update(['cancel_at_period_end' => false]);
    }

    public function downgradeToFree(User $user): ?Subscription
    {
        $plan = $this->access->defaultPlan();

        if (! $plan) {
            return null;
        }

        $subscription = $this->activate($user, $plan);

        foreach ($this->pendingRenewalInvoices($user) as $invoice) {
            $this->void($invoice);
        }

        return $subscription;
    }

    public function activate(
        User $user,
        Plan $plan,
        ?Invoice $invoice = null,
        ?CarbonInterface $periodStart = null,
        ?CarbonInterface $periodEnd = null,
        ?string $interval = null,
    ): Subscription {
        $subscription = DB::transaction(function () use ($user, $plan, $invoice, $periodStart, $periodEnd, $interval) {
            $subscription = Subscription::query()
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first() ?? new Subscription(['user_id' => $user->id]);
            $interval = $interval ?? $invoice?->interval ?? $subscription->interval ?? 'month';

            if ($plan->isFree()) {
                $start = $periodStart?->copy() ?? now();
                $end = null;
            } else {
                $start = $periodStart?->copy()
                    ?? $this->periodStart($user, $plan);
                $end = $periodEnd?->copy() ?? $this->addInterval($start, $interval);
            }

            $attributes = [
                'plan_id' => $plan->id,
                'status' => 'active',
                'interval' => $interval,
                'starts_at' => $start,
                'ends_at' => $end,
                'cancel_at_period_end' => false,
                'canceled_at' => null,
                'reminded_at' => null,
            ];

            if ($invoice) {
                $attributes['provider'] = $invoice->method ?: 'manual';
                $attributes['provider_ref'] = $invoice->reference;
            }

            $subscription->fill($attributes)->save();

            if ($invoice) {
                $invoice->forceFill([
                    'subscription_id' => $subscription->id,
                    'status' => 'paid',
                    'paid_at' => now(),
                    'method' => $invoice->method ?: 'manual',
                    'interval' => $interval,
                    'period_start' => $start,
                    'period_end' => $end,
                ])->save();

                if ($invoice->discount_code_id && $invoice->discount_cents > 0) {
                    DiscountRedemption::query()->firstOrCreate(
                        ['invoice_id' => $invoice->id],
                        [
                            'discount_code_id' => $invoice->discount_code_id,
                            'user_id' => $invoice->user_id,
                            'amount_cents' => $invoice->discount_cents,
                        ]
                    );
                }
            }

            return $subscription;
        });

        $this->forgetSiteCaches($user);

        return $subscription;
    }

    public function forgetSiteCaches(User $user): void
    {
        foreach ($user->sites()->get() as $site) {
            $this->staticCache->forgetSite($site);
        }
    }

    private function hasUsedDiscount(DiscountCode $code, User $user, Invoice $invoice): bool
    {
        return $code->invoices()
            ->where('user_id', $user->id)
            ->whereIn('status', ['pending', 'paid'])
            ->whereKeyNot($invoice->id)
            ->exists()
            || DiscountRedemption::query()
                ->where('discount_code_id', $code->id)
                ->where('user_id', $user->id)
                ->where('invoice_id', '!=', $invoice->id)
                ->exists();
    }

    /**
     * @return array{0: int, 1: int, 2: int, 3: int, 4: float}
     */
    private function amountsFor(int $subtotal, int $discountCents = 0): array
    {
        $rate = (float) (Settings::get('billing_tax_percent') ?? 0);
        $rate = max(0, min(100, round($rate, 2)));

        $discount = max(0, min($discountCents, $subtotal));
        $taxable = $subtotal - $discount;
        $tax = (int) round($taxable * $rate / 100);

        return [$subtotal, $discount, $tax, $taxable + $tax, $rate];
    }

    private function addInterval(CarbonInterface $start, string $interval): CarbonInterface
    {
        return $interval === 'year'
            ? $start->copy()->addYear()
            : $start->copy()->addMonth();
    }

    private function periodStart(User $user, Plan $plan): CarbonInterface
    {
        $subscription = $this->access->subscription($user);

        if ($subscription
            && $subscription->plan_id === $plan->id
            && $subscription->ends_at
            && $subscription->ends_at->isFuture()) {
            return $subscription->ends_at->copy();
        }

        return now();
    }

    private function createInvoice(
        User $user,
        Plan $plan,
        string $status,
        CarbonInterface $start,
        ?CarbonInterface $end,
        ?int $amountCents = null,
        ?string $reference = null,
        ?string $notes = null,
        string $interval = 'month',
        ?int $subscriptionId = null,
        ?array $meta = null,
    ): Invoice {
        return DB::transaction(function () use ($user, $plan, $status, $start, $end, $amountCents, $reference, $notes, $interval, $subscriptionId, $meta) {
            [$subtotal, $discount, $tax, $total, $rate] = $this->amountsFor($amountCents ?? $plan->priceFor($interval));

            $invoice = Invoice::create([
                'user_id' => $user->id,
                'plan_id' => $plan->id,
                'subscription_id' => $subscriptionId,
                'subtotal_cents' => $subtotal,
                'discount_cents' => $discount,
                'tax_cents' => $tax,
                'tax_percent' => $rate,
                'amount_cents' => $total,
                'currency' => $plan->currency,
                'interval' => $interval,
                'status' => $status,
                'period_start' => $start,
                'period_end' => $end,
                'paid_at' => $status === 'paid' ? now() : null,
                'method' => $status === 'paid' ? 'manual' : null,
                'reference' => $reference,
                'notes' => $notes,
                'meta' => $meta,
            ]);

            $invoice->forceFill([
                'number' => 'INV-'.now()->format('Y').'-'.str_pad((string) $invoice->id, 4, '0', STR_PAD_LEFT),
            ])->save();

            if ($status === 'paid') {
                $this->snapshotBillingDetails($invoice);
                $invoice->save();
            }

            return $invoice;
        });
    }

    private function snapshotBillingDetails(Invoice $invoice): void
    {
        $user = $invoice->user;

        if (! $user) {
            return;
        }

        $invoice->forceFill([
            'billing_name' => $user->billing_name,
            'billing_company' => $user->billing_company,
            'billing_vat_id' => $user->billing_vat_id,
            'billing_address_line1' => $user->billing_address_line1,
            'billing_address_line2' => $user->billing_address_line2,
            'billing_city' => $user->billing_city,
            'billing_postal_code' => $user->billing_postal_code,
            'billing_country' => $user->billing_country,
        ]);
    }

    /**
     * @return Collection<int, Invoice>
     */
    private function pendingRenewalInvoices(User $user, ?int $exceptInvoiceId = null, ?int $subscriptionId = null)
    {
        return Invoice::query()
            ->where('user_id', $user->id)
            ->where('status', 'pending')
            ->where('meta->type', 'plan_renewal')
            ->when($exceptInvoiceId, fn ($query) => $query->whereKeyNot($exceptInvoiceId))
            ->when($subscriptionId, fn ($query) => $query->where('subscription_id', $subscriptionId))
            ->get();
    }

    private function sendRenewalInvoice(Invoice $invoice): void
    {
        if (! $invoice->user) {
            return;
        }

        try {
            Mail::to($invoice->user->email)->queue((new PlanRenewalInvoice($invoice))->afterCommit());
        } catch (\Throwable $e) {
            Log::error('Could not send renewal invoice email', [
                'invoice' => $invoice->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function notifyAdmins(Invoice $invoice): void
    {
        try {
            foreach (User::query()->where('role', 'admin')->get() as $admin) {
                Mail::to($admin->email)->queue((new NewInvoiceRequested($invoice))->afterCommit());
            }
        } catch (\Throwable $e) {
            Log::error('Could not notify admins about a new invoice', [
                'invoice' => $invoice->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function sendPaidReceipt(Invoice $invoice): void
    {
        if (! $invoice->user) {
            return;
        }

        try {
            Mail::to($invoice->user->email)->queue((new InvoicePaid($invoice))->afterCommit());
        } catch (\Throwable $e) {
            Log::error('Could not send invoice receipt', [
                'invoice' => $invoice->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}

<?php

namespace App\Console\Commands;

use App\Mail\AdminSubscriptionExpired;
use App\Mail\SubscriptionExpired;
use App\Mail\SubscriptionPastDue;
use App\Mail\SubscriptionReminder;
use App\Models\Subscription;
use App\Services\Billing\BillingService;
use App\Services\Billing\PlanAccess;
use App\Services\Support\MailNotifier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SyncBilling extends Command
{
    protected $signature = 'billing:sync';

    protected $description = 'Create renewal invoices, expire subscriptions, downgrade canceled plans and send renewal reminders';

    public function handle(PlanAccess $access, BillingService $billing, MailNotifier $notifier): int
    {
        $lock = Cache::lock('billing:sync', 600);

        if (! $lock->get()) {
            $this->components->warn('Another billing sync is already in progress.');

            return self::SUCCESS;
        }

        try {
            return $this->sync($access, $billing, $notifier);
        } finally {
            $lock->release();
        }
    }

    private function sync(PlanAccess $access, BillingService $billing, MailNotifier $notifier): int
    {
        $expired = 0;
        $downgraded = 0;
        $reminded = 0;

        $subscriptions = Subscription::query()->with(['user', 'plan'])->get();

        foreach ($subscriptions as $subscription) {
            if (! $subscription->user) {
                continue;
            }

            if ($subscription->status === 'expired') {
                continue;
            }

            if ($subscription->cancel_at_period_end && $subscription->ends_at?->isPast()) {
                $billing->downgradeToFree($subscription->user);
                $downgraded++;

                continue;
            }

            if (! $subscription->ends_at || $subscription->ends_at->isFuture()) {
                if ($subscription->status === 'active' && $subscription->ends_at) {
                    $billing->ensureRenewalInvoice($subscription, $access->renewalLeadDays());
                }

                if ($subscription->status === 'active'
                    && $subscription->ends_at
                    && $access->reminderDays() > 0
                    && $subscription->ends_at->lessThanOrEqualTo(now()->addDays($access->reminderDays()))
                    && $subscription->reminded_at === null) {
                    $this->send($subscription, new SubscriptionReminder($subscription));
                    $subscription->update(['reminded_at' => now()]);
                    $reminded++;
                }

                continue;
            }

            $graceEnd = $subscription->ends_at->copy()->addDays($access->graceDays());

            if (now()->lessThan($graceEnd)) {
                if ($subscription->status !== 'past_due') {
                    $subscription->update(['status' => 'past_due']);
                    $this->send($subscription, new SubscriptionPastDue($subscription));
                }

                continue;
            }

            $subscription->update(['status' => 'expired']);
            $billing->forgetSiteCaches($subscription->user);
            $this->send($subscription, new SubscriptionExpired($subscription));
            $notifier->toAdmins(new AdminSubscriptionExpired($subscription));
            $expired++;
        }

        $this->info("Expired: {$expired}, downgraded: {$downgraded}, reminders: {$reminded}.");

        return self::SUCCESS;
    }

    private function send(Subscription $subscription, object $mail): void
    {
        try {
            Mail::to($subscription->user->email)->queue($mail->afterCommit());
        } catch (\Throwable $e) {
            Log::error('Could not send billing email', [
                'subscription' => $subscription->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}

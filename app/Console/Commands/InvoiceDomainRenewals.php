<?php

namespace App\Console\Commands;

use App\Models\DomainOrder;
use App\Services\Billing\BillingService;
use App\Services\Support\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class InvoiceDomainRenewals extends Command
{
    protected $signature = 'domains:renewals';

    protected $description = 'Create renewal orders and invoices before purchased domains expire';

    public function handle(BillingService $billing): int
    {
        $lock = Cache::lock('domains:renewals', 600);

        if (! $lock->get()) {
            $this->components->warn('Another domain renewal run is already in progress.');

            return self::SUCCESS;
        }

        try {
            return $this->sync($billing);
        } finally {
            $lock->release();
        }
    }

    private function sync(BillingService $billing): int
    {
        $leadDays = max(0, (int) config('domains.renewal_lead_days', 30));
        $created = 0;

        DomainOrder::query()
            ->where('status', DomainOrder::STATUS_COMPLETED)
            ->whereNotNull('completed_at')
            ->whereDoesntHave('renewals', fn ($query) => $query->where('status', '!=', DomainOrder::STATUS_CANCELLED))
            ->chunkById(200, function ($orders) use ($billing, $leadDays, &$created) {
                foreach ($orders as $order) {
                    if ($this->createRenewal($order, $billing, $leadDays)) {
                        $created++;
                    }
                }
            });

        $this->info("Domain renewal invoices created: {$created}.");

        return self::SUCCESS;
    }

    private function createRenewal(DomainOrder $order, BillingService $billing, int $leadDays): bool
    {
        $base = ($order->period_end ?? $order->completed_at->copy()->addYear())->copy();

        if (now()->lt($base->copy()->subDays($leadDays))) {
            return false;
        }

        if ($base->copy()->addDays($leadDays)->isPast()) {
            return false;
        }

        $renewal = DB::transaction(function () use ($order, $billing, $base) {
            $locked = DomainOrder::query()->lockForUpdate()->find($order->id);

            if (! $locked || $locked->status !== DomainOrder::STATUS_COMPLETED || $locked->hasOpenRenewal()) {
                return null;
            }

            $renewal = DomainOrder::create([
                'user_id' => $locked->user_id,
                'site_id' => $locked->site_id,
                'renewal_of_id' => $locked->id,
                'domain' => $locked->domain,
                'status' => DomainOrder::STATUS_PENDING_PAYMENT,
                'cost_cents' => $locked->cost_cents,
                'price_cents' => $locked->price_cents,
                'currency' => $locked->currency,
                'period_start' => $base,
                'period_end' => $base->copy()->addYear(),
            ]);

            $billing->createDomainInvoice($renewal);

            return $renewal->refresh();
        });

        if (! $renewal) {
            return false;
        }

        Audit::record('domain.renewal_invoiced', $renewal, [
            'domain' => $renewal->domain,
            'renewal_of_id' => $renewal->renewal_of_id,
            'invoice_id' => $renewal->invoice_id,
        ]);

        Log::info('Domain renewal invoice created', [
            'domain_order' => $renewal->id,
            'renewal_of_id' => $renewal->renewal_of_id,
            'domain' => $renewal->domain,
        ]);

        return true;
    }
}

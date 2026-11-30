<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Site;
use App\Models\SitePage;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        return view('admin.dashboard', [
            'usersCount' => User::query()->where('role', 'client')->count(),
            'sitesCount' => Site::count(),
            'verifiedDomains' => Site::whereNotNull('domain_verified_at')->count(),
            'publishedPages' => SitePage::where('is_published', true)->count(),
            'activeSubscriptions' => Subscription::query()->where('status', 'active')->count(),
            'mrrCents' => (int) Subscription::query()
                ->with('plan')
                ->where('status', 'active')
                ->get()
                ->sum(fn (Subscription $subscription) => $subscription->plan
                    ? (int) round($subscription->plan->priceFor($subscription->interval ?? 'month') / ($subscription->interval === 'year' ? 12 : 1))
                    : 0),
            'pendingInvoices' => Invoice::query()->where('status', 'pending')->count(),
            'recentSites' => Site::with('user')->withCount('pages')->latest()->limit(8)->get(),
        ]);
    }
}

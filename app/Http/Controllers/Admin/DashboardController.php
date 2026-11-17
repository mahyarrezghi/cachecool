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
            'usersCount' => User::count(),
            'sitesCount' => Site::count(),
            'verifiedDomains' => Site::whereNotNull('domain_verified_at')->count(),
            'publishedPages' => SitePage::where('is_published', true)->count(),
            'activeSubscriptions' => Subscription::query()->where('status', 'active')->whereNotNull('ends_at')->count(),
            'mrrCents' => (int) Subscription::query()
                ->join('plans', 'plans.id', '=', 'subscriptions.plan_id')
                ->where('subscriptions.status', 'active')
                ->sum('plans.price_cents'),
            'pendingInvoices' => Invoice::query()->where('status', 'pending')->count(),
            'recentSites' => Site::with('user')->withCount('pages')->latest()->limit(8)->get(),
        ]);
    }
}

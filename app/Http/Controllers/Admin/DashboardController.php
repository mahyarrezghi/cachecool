<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Models\SitePage;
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
            'recentSites' => Site::with('user')->withCount('pages')->latest()->limit(8)->get(),
        ]);
    }
}

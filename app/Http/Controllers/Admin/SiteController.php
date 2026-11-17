<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Site;
use Illuminate\View\View;

class SiteController extends Controller
{
    public function index(): View
    {
        return view('admin.sites', [
            'sites' => Site::with('user')->withCount('pages')->latest()->paginate(25),
        ]);
    }
}

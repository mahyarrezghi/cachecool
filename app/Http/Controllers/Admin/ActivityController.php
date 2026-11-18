<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ActivityController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q'));

        return view('admin.activity', [
            'logs' => ActivityLog::query()
                ->with('user')
                ->when($search !== '', fn ($query) => $query->where('action', 'like', '%'.$search.'%'))
                ->latest()
                ->paginate(50)
                ->withQueryString(),
            'search' => $search,
        ]);
    }
}

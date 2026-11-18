<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q'));

        $users = User::query()
            ->with('subscription.plan')
            ->withCount('sites')
            ->when($search !== '', function ($query) use ($search) {
                $term = '%'.$search.'%';

                $query->where(fn ($query) => $query->where('name', 'like', $term)->orWhere('email', 'like', $term));
            })
            ->latest()
            ->paginate(25)
            ->withQueryString();

        return view('admin.users', [
            'users' => $users,
            'search' => $search,
        ]);
    }

    public function updateRole(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'role' => ['required', Rule::in(['admin', 'client'])],
        ]);

        if ($user->isAdmin() && $data['role'] === 'client' && User::where('role', 'admin')->count() === 1) {
            return back()->withErrors(['role' => 'You cannot demote the last remaining admin.']);
        }

        $user->forceFill(['role' => $data['role']])->save();

        Audit::record('user.role_updated', $user, ['role' => $data['role']]);

        return back()->with('status', 'Role updated for '.$user->name.'.');
    }
}

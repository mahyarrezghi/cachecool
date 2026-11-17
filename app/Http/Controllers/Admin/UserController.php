<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(): View
    {
        return view('admin.users', [
            'users' => User::with('subscription.plan')->withCount('sites')->latest()->paginate(25),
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

        return back()->with('status', 'Role updated for '.$user->name.'.');
    }
}

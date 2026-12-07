<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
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

    public function suspend(Request $request, User $user): RedirectResponse
    {
        if ($request->user()->is($user)) {
            return back()->withErrors(['user' => 'You cannot suspend your own account.']);
        }

        if ($user->isSuspended()) {
            return back();
        }

        $user->forceFill(['suspended_at' => now()])->save();

        DB::table('sessions')->where('user_id', $user->id)->delete();

        Audit::record('user.suspended', $user);

        return back()->with('status', $user->name.' has been suspended.');
    }

    public function reactivate(User $user): RedirectResponse
    {
        if (! $user->isSuspended()) {
            return back();
        }

        $user->forceFill(['suspended_at' => null])->save();

        Audit::record('user.reactivated', $user);

        return back()->with('status', $user->name.' has been reactivated.');
    }

    public function sendPasswordReset(User $user): RedirectResponse
    {
        $status = Password::sendResetLink(['email' => $user->email]);

        if ($status !== Password::RESET_LINK_SENT) {
            return back()->withErrors(['user' => __($status)]);
        }

        return back()->with('status', 'Password reset link sent to '.$user->email.'.');
    }

    public function resendVerification(User $user): RedirectResponse
    {
        if ($user->hasVerifiedEmail()) {
            return back()->withErrors(['user' => $user->name.' has already verified their email address.']);
        }

        $user->sendEmailVerificationNotification();

        return back()->with('status', 'Verification link sent to '.$user->email.'.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($request->user()->is($user)) {
            return back()->withErrors(['user' => 'You cannot delete your own account here.']);
        }

        DB::table('sessions')->where('user_id', $user->id)->delete();

        Audit::record('user.deleted', $user, ['name' => $user->name, 'email' => $user->email]);

        $user->delete();

        return redirect()
            ->route('admin.users.index')
            ->with('status', $user->name.' and their data have been deleted.');
    }
}

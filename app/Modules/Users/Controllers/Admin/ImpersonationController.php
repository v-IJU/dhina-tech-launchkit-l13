<?php

declare(strict_types=1);

namespace App\Modules\Users\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * "Sign in as" another user to see exactly what they see. Logged in the
 * activity log. Super admins cannot be impersonated.
 */
class ImpersonationController extends Controller
{
    public function start(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()->can('users.impersonate'), 403);
        abort_if($user->isSuperAdmin() || $user->is($request->user()), 403, __('This account cannot be impersonated.'));
        abort_unless($request->user()->canManage($user), 403, __('This account has permissions you don\'t have, so you can\'t sign in as it.'));
        abort_if($request->session()->has('impersonator_id'), 422, __('Return to your own account first.'));

        activity('auth')->causedBy($request->user())->performedOn($user)->event('impersonate')->log("Started signing in as {$user->name}");

        $request->session()->put('impersonator_id', $request->user()->id);
        Auth::guard('web')->login($user);

        return redirect()->route('admin.dashboard')->with('success', __('You are now signed in as :name.', ['name' => $user->name]));
    }

    public function stop(Request $request): RedirectResponse
    {
        $originalId = $request->session()->pull('impersonator_id');
        abort_unless($originalId, 403);

        $original = User::query()->findOrFail($originalId);
        $request->session()->put('impersonation_ending', true);   // not a new sign-in (LoginRecorder)
        Auth::guard('web')->login($original);
        $request->session()->forget('impersonation_ending');
        $request->session()->regenerate();
        activity('auth')->causedBy($original)->event('impersonate')->log('Stopped signing in as another user');

        return redirect()->route('admin.users.index')->with('success', __('Welcome back to your own account.'));
    }
}

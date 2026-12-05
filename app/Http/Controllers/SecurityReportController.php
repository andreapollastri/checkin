<?php

namespace App\Http\Controllers;

use App\Enums\AccessEvent;
use App\Models\AccessLog;
use App\Models\User;
use App\Notifications\SecurityAlert;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * "This was not me", from the email about a new sign-in or a locked account (a signed link valid
 * for seven days). Reporting signs the account out everywhere — sessions, "remember me" and the
 * tokens of every application —, sends a link to choose a new password, and alerts the
 * administrators. It does not need the password: whoever has the mailbox has the account anyway.
 */
class SecurityReportController extends Controller
{
    public function show(AccessLog $log): View
    {
        abort_unless($log->user instanceof User, 404);

        return view('pages.security.report', ['entry' => $log, 'done' => $log->reported_at !== null]);
    }

    public function store(Request $request, AccessLog $log): View
    {
        $user = $log->user;
        abort_unless($user instanceof User, 404);

        if ($log->reported_at === null) {
            $log->forceFill(['reported_at' => now()])->save();
            $this->secure($user);

            $report = AccessLog::record(AccessEvent::Reported, $user, context: ['entry' => $log->getKey(), 'event' => $log->event->value]);

            if (config('checkin.security.alert_administrators', true)) {
                $administrators = User::query()->where('role', 'admin')->whereNull('suspended_at')->get();
                rescue(fn () => Notification::send($administrators, new SecurityAlert($report)));
            }

            // This browser too, when it is signed in as that person.
            if ($request->user()?->is($user)) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }
        }

        return view('pages.security.report', ['entry' => $log->fresh(), 'done' => true]);
    }

    private function secure(User $user): void
    {
        // Every application: access and refresh tokens.
        $tokens = $user->tokens()->pluck('id');
        $user->tokens()->update(['revoked' => true]);
        DB::table('oauth_refresh_tokens')->whereIn('access_token_id', $tokens)->update(['revoked' => true]);

        // Every browser: the sessions kept in the database, and "remember me".
        if (config('session.driver') === 'database') {
            DB::table((string) config('session.table', 'sessions'))->where('user_id', $user->getKey())->delete();
        }

        $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();

        rescue(fn () => Password::broker()->sendResetLink(['email' => $user->email]));
    }
}

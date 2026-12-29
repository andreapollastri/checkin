<?php

namespace App\Http\Controllers\Settings;

use App\Enums\AccessEvent;
use App\Http\Controllers\Controller;
use App\Models\AccessLog;
use App\Models\Client;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Passkeys\Passkey;

/**
 * GET /settings/profile/export — everything Checkin holds about the person who asks, as a JSON
 * file (GDPR, art. 15 and 20: access and portability).
 *
 * Secrets are not personal data to hand out: no password hash, no authenticator secret, no
 * recovery code, no passkey key material, no token. What is there says that they exist.
 */
class PersonalDataController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $data = [
            'exported_at' => now()->toIso8601String(),
            'issuer' => rtrim((string) config('app.url'), '/'),
            'account' => [
                'subject' => $user->uuid,
                'name' => $user->name,
                'email' => $user->email,
                'email_verified_at' => $user->email_verified_at?->toIso8601String(),
                'username' => $user->username,
                'role' => $user->role->value,
                'created_at' => $user->created_at?->toIso8601String(),
                'updated_at' => $user->updated_at?->toIso8601String(),
                'last_login_at' => $user->last_login_at?->toIso8601String(),
                'suspended_at' => $user->suspended_at?->toIso8601String(),
            ],
            'second_factors' => [
                'authenticator_app' => $user->hasEnabledTwoFactorAuthentication(),
                'codes_by_email' => $user->usesEmailCodes(),
                'passkeys' => $user->passkeys()->orderBy('id')->get()->map(fn (Passkey $passkey): array => [
                    'name' => $passkey->name,
                    'created_at' => $passkey->created_at?->toIso8601String(),
                    'last_used_at' => $passkey->last_used_at?->toIso8601String(),
                ])->all(),
            ],
            'connected_accounts' => $user->socialAccounts()->orderBy('id')->get()->map(fn (SocialAccount $account): array => [
                'provider' => $account->provider->value,
                'identifier' => $account->provider_id,
                'email' => $account->email,
                'name' => $account->name,
                'nickname' => $account->nickname,
                'connected_at' => $account->created_at?->toIso8601String(),
                'last_used_at' => $account->last_used_at?->toIso8601String(),
            ])->all(),
            'applications' => $user->accessibleClients()->get()->map(fn (Client $client): array => [
                'name' => $client->name,
                'roles' => $user->rolesFor($client),
            ])->all(),
            // What the audit log says about the account, for as long as it is kept.
            'activity' => $user->accessLogs()->with('client:id,name')->orderBy('id')->get()->map(fn (AccessLog $entry): array => [
                'at' => $entry->created_at->toIso8601String(),
                'event' => $entry->event->value,
                'application' => $entry->client?->name,
                'address' => $entry->ip_address,
                'browser' => $entry->user_agent,
            ])->all(),
        ];

        AccessLog::record(AccessEvent::DataExported, $user);

        return response()->json($data, 200, [
            'Content-Disposition' => 'attachment; filename="'.str($user->name)->slug()->append('-checkin-data-', now()->format('Ymd'), '.json')->value().'"',
            'Cache-Control' => 'no-store',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}

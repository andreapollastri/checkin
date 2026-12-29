<?php

namespace App\Http\Controllers;

use App\Branding\Branding;
use Illuminate\Http\Response;

/**
 * GET /.well-known/security.txt (RFC 9116): where somebody who found a weakness in this
 * installation writes. Published when CHECKIN_SECURITY_CONTACT is set.
 */
class SecurityTxtController extends Controller
{
    public function __invoke(Branding $branding): Response
    {
        $contact = trim((string) config('checkin.security.contact'));

        abort_if($contact === '', 404);

        if (filter_var($contact, FILTER_VALIDATE_EMAIL) !== false) {
            $contact = 'mailto:'.$contact;
        }

        abort_unless(preg_match('~^(mailto:[^\s]+@[^\s]+|https://[^\s]+)$~', $contact) === 1, 404);

        $lines = [
            'Contact: '.$contact,
            // Looked after: the file says until when it can be relied on, a month ahead.
            'Expires: '.now()->addMonth()->startOfDay()->toIso8601ZuluString(),
            'Canonical: '.$branding->url().'/.well-known/security.txt',
            'Preferred-Languages: en',
        ];

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}

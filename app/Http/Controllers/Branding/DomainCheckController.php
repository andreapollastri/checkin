<?php

namespace App\Http\Controllers\Branding;

use App\Branding\DomainCheck;
use Illuminate\Http\JsonResponse;

/**
 * GET /.well-known/checkin-domain — what Checkin asks itself at a domain before using it
 * (App\Branding\DomainCheck). Answers only while a check is running.
 */
class DomainCheckController
{
    public function __invoke(DomainCheck $check): JsonResponse
    {
        abort_if(($proof = $check->answer()) === null, 404);

        return response()->json(['checkin' => $proof])->header('Cache-Control', 'no-store');
    }
}

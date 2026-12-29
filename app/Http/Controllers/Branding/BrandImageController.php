<?php

namespace App\Http\Controllers\Branding;

use App\Branding\Branding;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * GET /branding/{kind}/{hash} — a picture of Administration → Branding: the one of the sign-in
 * page, the logo, the logo for the dark theme, the icon of the browser tab.
 *
 * Public, like the pages they belong to. A file was drawn again when it was uploaded
 * (App\Branding\BrandImage); it is served with the type recorded then, never one guessed from its
 * bytes, and as a document that may do nothing at all.
 */
class BrandImageController
{
    public function __invoke(Branding $branding, string $kind, string $hash): Response
    {
        $image = $branding->picture($kind);

        abort_if($image === null || ! hash_equals($image['hash'], $hash), 404);

        $disk = Storage::disk(Branding::DISK);

        abort_unless($disk->exists($image['path']), 404);

        return response((string) $disk->get($image['path']), 200, [
            'Content-Type' => $image['mime'],
            'Content-Disposition' => 'inline; filename="'.$kind.'.'.pathinfo($image['path'], PATHINFO_EXTENSION).'"',
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cross-Origin-Resource-Policy' => 'same-origin',
        ]);
    }
}

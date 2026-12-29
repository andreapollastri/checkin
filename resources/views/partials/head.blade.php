@php($brand = app(\App\Branding\Branding::class))
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
{{-- A sign-in page has nothing for a search engine, and its address must not leave with a link. --}}
<meta name="robots" content="noindex, nofollow" />
<meta name="referrer" content="same-origin" />

<title>
    {{ filled($title ?? null) ? $title.' - '.$brand->name() : $brand->name() }}
</title>

@if (($icon = $brand->favicon()) !== null)
    {{-- The icon uploaded in Administration → Branding: a square drawn again by this installation. --}}
    <link rel="icon" href="{{ $icon['url'] }}" type="{{ $icon['type'] }}">
    <link rel="apple-touch-icon" href="{{ $icon['url'] }}">
@else
    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
@endif

{{-- The typeface chosen in Administration → Branding, served by this installation; "System" loads none. --}}
@if (($fontAlias = $brand->font()->alias()) !== null)
    @fonts([$fontAlias])
@endif

@vite(['resources/css/app.css', 'resources/js/app.js'])
@if ($brand->isCustomized())
    {{-- Colours computed by App\Branding and a font of its list: nothing typed by a person is written here. --}}
    <style @if ($nonce = \Illuminate\Support\Facades\Vite::cspNonce()) nonce="{{ $nonce }}" @endif data-brand>{!! $brand->css() !!}</style>
@endif
{{-- The nonce of the response (App\Http\Middleware\SecurityHeaders): Flux writes an inline script here. --}}
@fluxAppearance(['nonce' => \Illuminate\Support\Facades\Vite::cspNonce()])

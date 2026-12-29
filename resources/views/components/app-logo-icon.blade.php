{{--
    The logo: the one uploaded in Administration → Branding — drawn again when it arrived and served
    by this installation —, or the padlock in Checkin's pinks or in the brand colours
    (App\Branding\Branding::padlock(): computed hex values). `size` is its height in Tailwind's
    scale: a padlock or a compact logo fills a square of that side, a wordmark is as wide as it needs.
--}}
@props(['size' => '8'])

@php
    $brand = app(\App\Branding\Branding::class);
    $picture = $brand->logoImage();
    $dark = $brand->logoDarkUrl();
    $wide = $brand->logoIsWide();

    $box = match ((string) $size) {
        '7' => $wide ? 'h-7 w-auto max-w-44' : 'size-7',
        '9' => $wide ? 'h-9 w-auto max-w-56' : 'size-9',
        default => $wide ? 'h-8 w-auto max-w-44' : 'size-8',
    };
@endphp

@if ($picture !== null)
    {{-- A wordmark is the name: it says it to a screen reader too. Beside a written name the logo is decoration. --}}
    <img src="{{ $brand->logoUrl() }}" alt="{{ $wide ? $brand->name() : '' }}" @if ($picture['width'] > 0) width="{{ $picture['width'] }}" height="{{ $picture['height'] }}" @endif decoding="async" {{ $attributes->class([$box, 'object-contain', 'dark:hidden' => $dark !== null]) }} data-brand-logo />
    @if ($dark !== null)
        <img src="{{ $dark }}" alt="{{ $wide ? $brand->name() : '' }}" decoding="async" {{ $attributes->class([$box, 'hidden object-contain dark:block']) }} data-brand-logo="dark" />
    @endif
@else
    @php($logo = $brand->padlock())
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32" aria-hidden="true" {{ $attributes->class([$box]) }}>
      <rect width="32" height="32" rx="7" fill="{{ $logo['ground'] }}"/>
      <path d="M10 14.2v-3.1a5.4 5.4 0 0 1 10.8 0v3.1" fill="none" stroke="{{ $logo['body'] }}" stroke-width="2.6" stroke-linecap="round"/>
      <rect x="5.8" y="13" width="19.2" height="14" rx="4.2" fill="{{ $logo['body'] }}"/>
      <circle cx="12.1" cy="18.6" r="1.35" fill="{{ $logo['ground'] }}"/>
      <circle cx="18.7" cy="18.6" r="1.35" fill="{{ $logo['ground'] }}"/>
      <circle cx="9.7" cy="21.3" r="1.05" fill="{{ $logo['cheek'] }}"/>
      <circle cx="21" cy="21.3" r="1.05" fill="{{ $logo['cheek'] }}"/>
      <path d="M13 21.4q2.4 2.3 4.8 0" fill="none" stroke="{{ $logo['ground'] }}" stroke-width="1.4" stroke-linecap="round"/>
      <circle cx="25.9" cy="25.9" r="4.3" fill="{{ $logo['badge'] }}" stroke="{{ $logo['ground'] }}" stroke-width="1.3"/>
      <path d="M24 26l1.25 1.25 2.4-2.6" fill="none" stroke="{{ $logo['ground'] }}" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
    </svg>
@endif

{{-- The other half of the door, from 1024px: the picture chosen in Administration → Branding, or an abstract composition in the brand colours; the motto and what this is. --}}
@php
    $brand = app(\App\Branding\Branding::class);
    [$mottoFirst, $mottoSecond] = $brand->headline();
    $picture = $brand->imageUrl();
@endphp
<aside @class(['door-art', 'door-art--picture' => $picture !== null]) aria-hidden="true">
    @if ($picture !== null)
        <img class="door-picture" src="{{ $picture }}" alt="" decoding="async" />
    @endif
    <div class="door-figure">
        @if ($picture === null)
            @include('partials.door-art', ['door' => $brand->door()])
        @endif
    </div>
    <div class="door-copy">
        <p class="door-eyebrow">{{ __('Single sign-on') }}</p>
        <h2 class="door-motto">{{ $mottoFirst }}@if ($mottoSecond !== null) <span>{{ $mottoSecond }}</span>@endif</h2>
        <p class="door-caption">{{ $brand->caption() }}</p>
    </div>
</aside>

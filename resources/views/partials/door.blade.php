{{-- The other half of the door, from 1024px: an abstract composition in Checkin's colours, its motto and what it is. --}}
<aside class="door-art" aria-hidden="true">
    <div class="door-figure">
        @include('partials.door-art')
    </div>
    <div class="door-copy">
        <p class="door-eyebrow">{{ __('Single sign-on') }}</p>
        <h2 class="door-motto">{{ __('One account.') }} <span>{{ __('Every app.') }}</span></h2>
        <p class="door-caption">{{ __('Sign in once, with a passkey, and open every app of the family you may use.') }}</p>
    </div>
</aside>

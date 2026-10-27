<div {{ $attributes->merge(['class' => 'pointer-events-none absolute inset-0 overflow-hidden bg-neutral-950']) }} aria-hidden="true">
    {{-- Soft colour fields --}}
    <div class="auth-artwork-drift absolute -top-1/4 -left-1/4 size-[70vmax] rounded-full bg-indigo-600/40 blur-3xl"></div>
    <div class="auth-artwork-drift absolute -bottom-1/3 left-1/4 size-[60vmax] rounded-full bg-fuchsia-600/30 blur-3xl [animation-delay:-8s]"></div>
    <div class="auth-artwork-drift absolute top-1/4 -right-1/4 size-[50vmax] rounded-full bg-cyan-500/25 blur-3xl [animation-delay:-16s]"></div>

    {{-- Geometric composition --}}
    <svg class="absolute inset-0 size-full" viewBox="0 0 1200 900" preserveAspectRatio="xMidYMid slice" fill="none" xmlns="http://www.w3.org/2000/svg">
        <defs>
            <pattern id="auth-grid" width="48" height="48" patternUnits="userSpaceOnUse">
                <path d="M48 0H0V48" stroke="white" stroke-opacity="0.05" />
            </pattern>
            <linearGradient id="auth-stroke" x1="0" y1="0" x2="1" y2="1">
                <stop offset="0" stop-color="#a5b4fc" />
                <stop offset="0.5" stop-color="#f0abfc" />
                <stop offset="1" stop-color="#67e8f9" />
            </linearGradient>
            <linearGradient id="auth-fill" x1="0" y1="0" x2="1" y2="1">
                <stop offset="0" stop-color="#6366f1" stop-opacity="0.55" />
                <stop offset="1" stop-color="#d946ef" stop-opacity="0.15" />
            </linearGradient>
            <radialGradient id="auth-glow" cx="0.5" cy="0.5" r="0.5">
                <stop offset="0" stop-color="#ffffff" stop-opacity="0.35" />
                <stop offset="1" stop-color="#ffffff" stop-opacity="0" />
            </radialGradient>
        </defs>

        <rect width="1200" height="900" fill="url(#auth-grid)" />

        {{-- Concentric orbits --}}
        <g stroke="url(#auth-stroke)" stroke-opacity="0.35">
            <circle cx="620" cy="430" r="140" />
            <circle cx="620" cy="430" r="220" stroke-dasharray="2 10" />
            <circle cx="620" cy="430" r="310" stroke-opacity="0.2" />
            <circle cx="620" cy="430" r="420" stroke-dasharray="1 14" stroke-opacity="0.18" />
        </g>

        {{-- Core shapes --}}
        <circle cx="620" cy="430" r="190" fill="url(#auth-glow)" />
        <path d="M620 290 L760 430 L620 570 L480 430 Z" fill="url(#auth-fill)" stroke="url(#auth-stroke)" stroke-opacity="0.6" />
        <rect x="690" y="210" width="170" height="170" rx="36" transform="rotate(18 775 295)" fill="#22d3ee" fill-opacity="0.08" stroke="url(#auth-stroke)" stroke-opacity="0.45" />
        <circle cx="430" cy="610" r="70" fill="#a855f7" fill-opacity="0.18" stroke="url(#auth-stroke)" stroke-opacity="0.4" />

        {{-- Flowing lines --}}
        <g stroke="url(#auth-stroke)" stroke-linecap="round" fill="none">
            <path d="M-40 720 C 220 560, 380 820, 640 660 S 1040 520, 1260 640" stroke-opacity="0.45" stroke-width="1.5" />
            <path d="M-40 760 C 240 610, 400 860, 660 700 S 1060 570, 1260 690" stroke-opacity="0.25" />
            <path d="M-40 160 C 200 260, 360 60, 620 150 S 980 300, 1260 180" stroke-opacity="0.2" />
        </g>

        {{-- Orbiting points --}}
        <g fill="#ffffff">
            <circle cx="840" cy="430" r="4" fill-opacity="0.9" />
            <circle cx="500" cy="235" r="3" fill-opacity="0.7" />
            <circle cx="400" cy="430" r="2.5" fill-opacity="0.6" />
            <circle cx="900" cy="640" r="3" fill-opacity="0.5" />
            <circle cx="310" cy="300" r="2" fill-opacity="0.4" />
            <circle cx="1010" cy="250" r="2" fill-opacity="0.4" />
        </g>
    </svg>

    {{-- Vignette for depth --}}
    <div class="absolute inset-0 bg-[radial-gradient(ellipse_at_center,transparent_40%,rgb(10_10_10/0.85)_100%)]"></div>
</div>

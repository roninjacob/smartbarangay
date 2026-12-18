@extends('layouts.app')
@section('title', 'Request barangay documents online')
@section('content')
{{-- Public landing page: the bay of Calayo, the services, the voyage of a request, what to prepare and the QR pickup.
     Words, links and rules come from LandingPresenter; landing.js adds the boat, the tabs and the checklist, and without
     it everything is simply shown. --}}
<div class="landing" data-landing>
    <header class="lp-header" data-lp-header>
        <nav class="navbar navbar-expand-lg lp-bar" aria-label="Public navigation">
            <svg class="lp-bar-tide" viewBox="0 -24 360 76" preserveAspectRatio="xMinYMax meet" aria-hidden="true" focusable="false">
                <path d="M0 4C78 45 111 55 184 37S290 37 360 52H0Z"/>
                <path d="M0 25C105 -6 126 75 246 35Q301 17 360 52H0Z"/>
            </svg>
            <a class="lp-brand" href="{{ route('home') }}">
                <x-brand-mark/>
                <span>
                    <strong>Smart<span class="sb-wordmark-gold">Barangay</span></strong>
                    <small><x-app-icon name="pin"/><span><span class="lp-locality">Barangay </span>Calayo &middot; Nasugbu, Batangas</span></small>
                </span>
            </a>
            <x-theme-toggle class="lp-theme" />
            <button class="navbar-toggler lp-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#public-nav" aria-controls="public-nav" aria-expanded="false" aria-label="Toggle public navigation">
                <x-app-icon name="menu"/><x-app-icon name="close"/>
            </button>
            <div class="collapse navbar-collapse" id="public-nav">
                <ul class="navbar-nav lp-nav-links">
                    @foreach($page::NAV as $anchor => $label)
                        <li class="nav-item">
                            <a class="nav-link" href="#{{ $anchor }}" data-lp-nav="{{ $anchor }}">
                                {{ $label }}
                                <svg class="lp-nav-wave" viewBox="0 0 36 8" aria-hidden="true" focusable="false">
                                    <path d="M2 5 Q6 1 10 4 T18 4 T26 4 T34 3" pathLength="1"/>
                                </svg>
                            </a>
                        </li>
                    @endforeach
                </ul>
                <div class="lp-nav-actions">
                    @if($page->signedIn())
                        <a class="btn btn-primary" href="{{ $page->entryUrl() }}">{{ $page->entryLabel() }}<x-app-icon name="arrow"/></a>
                    @else
                        <a class="btn btn-ghost" href="{{ route('login') }}">Sign In</a>
                        <a class="btn btn-primary" href="{{ route('register') }}">Register<x-app-icon name="arrow"/></a>
                    @endif
                </div>
            </div>
        </nav>
    </header>

    <main id="main-content">
        {{-- Hero: the bay, with a boat that follows the mouse or a tap --}}
        <section class="lp-hero scene-sky" aria-labelledby="hero-title" data-ambient data-tilt-stage data-lp-bay>
            <button type="button" class="lp-sky" data-lp-sky aria-label="Change the sky between day and night" title="Day or night?"><x-ui.sky-light/></button>
            <svg class="lp-clouds" viewBox="0 0 1200 160" preserveAspectRatio="xMidYMin slice" aria-hidden="true" focusable="false">
                <path class="cloud is-late" d="M560 58a16 16 0 0 1 16-16 24 24 0 0 1 44-6 20 20 0 0 1 22 22Z"/><path class="cloud" d="M900 118a18 18 0 0 1 18-18 27 27 0 0 1 50-7 22 22 0 0 1 24 25Z"/>
                <path class="sky-night shooting-star" d="M430 34 384 58" stroke="#FFFFFF" stroke-width="2.500" stroke-linecap="round"/>
            </svg>
            <div class="lp-container lp-hero-grid">
                <div class="lp-hero-copy">
                    <p class="lp-eyebrow"><x-app-icon name="pin"/>Barangay Calayo, Nasugbu</p>
                    <h1 id="hero-title" class="lp-hero-title">Request barangay documents <span class="lp-highlight">online.<svg viewBox="0 0 200 14" preserveAspectRatio="none" aria-hidden="true" focusable="false"><path d="M3 10 C 50 3, 120 3, 197 8" pathLength="1"/></svg></span></h1>
                    <p class="lp-hero-lead">Choose a service, pick a schedule, follow your request, then claim your document at the barangay hall with a QR ticket.</p>
                    <div class="lp-actions">
                        @if($page->signedIn())
                            <a class="btn btn-primary btn-lg lp-arrow" href="{{ $page->entryUrl() }}">{{ $page->entryLabel() }}<x-app-icon name="arrow"/></a>
                            <a class="btn btn-secondary btn-lg" href="{{ $page->requestsUrl() }}">{{ $page->requestsLabel() }}</a>
                        @else
                            <a class="btn btn-primary btn-lg lp-arrow" href="{{ $page->startUrl() }}">Request a Document<x-app-icon name="arrow"/></a>
                            <a class="btn btn-secondary btn-lg" href="{{ route('register') }}">Create an Account</a>
                        @endif
                    </div>
                </div>

                {{-- A sample ticket. Its status goes through the real steps of a request. --}}
                <div class="lp-preview" aria-hidden="true">
                    <div class="lp-pass" data-tilt>
                        <div class="lp-pass-stub"><span class="lp-pass-code">@include('partials.landing-qr')</span><small>QR ticket</small></div>
                        <div class="lp-pass-body">
                            <div class="lp-pass-top"><x-certificate-art/><div class="min-w-0"><small>Sample request</small><strong>{{ $services->first()?->name ?? 'Barangay document' }}</strong></div></div>
                            <span class="lp-chip" data-lp-status-cycle='@json($page->previewStatuses())' data-tone="pending">Pending</span>
                            <ol class="lp-pass-stops" data-lp-pass-stops>@foreach(['document', 'search', 'check', 'bag'] as $icon)<li @class(['is-done' => $loop->first])><x-app-icon :name="$icon"/></li>@endforeach</ol>
                            <p><x-app-icon name="calendar"/>Your chosen day and session</p>
                        </div>
                    </div>
                    <div class="lp-toast"><span><x-app-icon name="bell"/></span><b>Status updated</b></div>
                    <div class="lp-toast is-second"><span><x-app-icon name="check"/></span><b>QR verified</b></div>
                </div>
            </div>

            <div class="lp-bay" aria-hidden="true">
                <x-sea-scene layer="back"/>
                @include('partials.landing-shore')
                <span class="lp-boat" data-lp-boat><x-sailboat/></span>
                <x-sea-scene layer="front"/>
            </div>
        </section>

        <ul class="lp-container lp-facts" aria-label="Service facts">
            <li class="u-spot" data-lp-reveal><span class="lp-know-icon" aria-hidden="true"><x-app-icon name="services"/></span><div><strong><span data-lp-count="{{ $activeServiceCount }}">{{ $activeServiceCount }}</span> {{ \Illuminate\Support\Str::plural('service', $activeServiceCount) }}</strong><small>open for online requests</small></div></li>
            <li class="u-spot" data-lp-reveal style="--lp-delay: 70ms"><span class="lp-know-icon" aria-hidden="true"><x-app-icon name="calendar"/></span><div><strong>Your own schedule</strong><small>pick an open day and session</small></div></li>
            <li class="u-spot" data-lp-reveal style="--lp-delay: 140ms"><span class="lp-know-icon" aria-hidden="true"><x-app-icon name="bell"/></span><div><strong>Updates on every step</strong><small>right in your account</small></div></li>
            <li class="u-spot" data-lp-reveal style="--lp-delay: 210ms"><span class="lp-know-icon" aria-hidden="true"><x-app-icon name="qr"/></span><div><strong>QR-verified pickup</strong><small>at the barangay hall</small></div></li>
        </ul>

        {{-- Services --}}
        <section class="lp-section lp-coast" id="services" aria-labelledby="services-title">
            @include('partials.landing-tide')
            <div class="lp-container">
                <svg class="lp-sky-art lp-folder" viewBox="0 0 360 170" aria-hidden="true" focusable="false">
                    <ellipse cx="186" cy="150" rx="98" ry="9" fill="currentColor" opacity=".12"/>
                    <path fill="#215492" d="M104 137 88 48Q87 38 98 38H151L169 53H252V137Z"/>
                    <g class="lp-files">
                        <rect x="130" y="21" width="110" height="96" rx="9" fill="#87baf2" transform="rotate(9 185 69)"/>
                        <g transform="rotate(-6 174 72)">
                            <rect x="113" y="22" width="112" height="99" rx="9" fill="white" stroke="#96bbe1" stroke-width="3"/>
                            <path d="M129 40h34m-34 13h77m-77 13h56" stroke="#729cc9" stroke-width="6" stroke-linecap="round"/>
                        </g>
                    </g>
                    <path fill="#447fca" d="M104 141 115 81Q117 73 127 73H206L221 62H268Q277 62 274 72L257 133Q255 141 246 141Z"/>
                    <path fill="#6ea7ee" d="M108 123 115 81Q117 73 127 73H206L221 62H268Q277 62 274 72Q183 78 108 123"/>
                    <circle fill="#ffce61" cx="238" cy="123" r="26" stroke="#fff" stroke-width="4"/>
                    <path d="m227 123 8 8 15-17" fill="none" stroke="#153868" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/>
                    <path class="lp-glint" fill="#e5aa36" d="m60 77 5 12 12 5-12 5-5 12-5-12-12-5 12-5Zm229-57 4 10 10 4-10 4-4 10-4-10-10-4 10-4Z"/>
                </svg>
                <div class="lp-section-head" data-lp-reveal>
                    <p class="lp-eyebrow"><x-app-icon name="document"/>Services</p>
                    <h2 id="services-title">Which document do you need?</h2>
                    <p>Each card shows the fee and how many requirements to prepare. Sign in to see the full list of requirements and open schedules.</p>
                </div>
                <div class="lp-services">
                    @forelse($services as $service)
                        @php($fee = $page->fee($service))
                        <article @class(['lp-service', 'u-spot', 'lp-service-featured' => $page->isFeatured($loop->index, $loop->count)]) data-lp-reveal style="--lp-delay: {{ min($loop->index, 5) * 60 }}ms">
                            <div class="lp-service-top">
                                <x-certificate-art/>
                                <div class="min-w-0"><h3>{{ $service->name }}</h3>@if($fee)<span @class(['lp-fee', 'is-free' => $fee === 'Free'])>{{ $fee }}</span>@endif</div>
                            </div>
                            <p class="lp-service-desc">{{ $service->description ?: "Sign in to review this service's requirements." }}</p>
                            <div class="lp-service-foot">
                                <span class="lp-service-req"><x-app-icon name="bag"/>@if($service->service_requirements_count > 0){{ $service->service_requirements_count }} {{ \Illuminate\Support\Str::plural('requirement', $service->service_requirements_count) }}@else No files needed @endif</span>
                                <a class="lp-link lp-arrow" href="{{ $page->startUrl() }}">{{ $page->serviceLinkLabel() }}<x-app-icon name="arrow"/><span class="visually-hidden">: {{ $service->name }}</span></a>
                            </div>
                        </article>
                    @empty
                        <div class="lp-empty"><x-ui.illustration name="services"/><h3 class="h5">Services will appear here when available.</h3><p>Please check back or visit the Barangay Calayo office for assistance.</p></div>
                    @endforelse
                </div>
                @if($services->hasPages())<div class="lp-pagination">{{ $services->links('pagination.civic', ['showSummary' => true]) }}</div>@endif
            </div>
        </section>

        {{-- How it works: the same voyage as the New request page. Tap a stop and the boat sails there. --}}
        <section class="lp-section lp-surface-soft lp-coast" id="how-it-works" aria-labelledby="how-title">
            @include('partials.landing-tide')
            <div class="lp-container">
                <svg class="lp-sky-art lp-map" viewBox="0 0 410 160" aria-hidden="true" focusable="false">
                    <path class="lp-trail" d="M33 101C89 -35 194 191 243 91S296 117 347 100" fill="none" stroke="currentColor" stroke-width="3" stroke-dasharray="6 8"/>
                    <g fill="#437ec1" stroke="#fff" stroke-width="4">
                        <circle cx="33" cy="101" r="10"/><circle cx="125" cy="62" r="10"/><circle cx="221" cy="116" r="10"/>
                    </g>
                    <ellipse cx="347" cy="108" rx="29" ry="7" fill="currentColor" opacity=".2"/>
                    <g class="lp-files">
                        <path fill="#23568f" d="M347 105Q310 70 310 49a37 37 0 1 1 74 0Q384 70 347 105Z"/>
                        <circle cx="347" cy="49" r="22" fill="#ffce61"/>
                        <path d="m337 48 8 8 13-15" stroke="#17365e" stroke-width="5" fill="none" stroke-linecap="round" stroke-linejoin="round"/>
                    </g>
                </svg>
                <div class="lp-section-head" data-lp-reveal>
                    <p class="lp-eyebrow"><x-app-icon name="list"/>4 steps</p>
                    <h2 id="how-title">How it works</h2>
                    <p>Tap a stop to see what you do there and what the office does.</p>
                </div>
                <div class="rr-voyage lp-voyage scene-sky" data-ambient data-lp-tabs data-lp-reveal style="--step: 1">
                    <x-ui.sky-light class="rr-voyage-sky"/>
                    <div class="lp-voyage-panels">
                        @foreach($page->steps() as $step)
                            <article class="lp-voyage-panel" id="step-{{ $loop->iteration }}" data-lp-panel>
                                <p class="lp-eyebrow"><x-app-icon :name="$step['icon']"/>Step {{ $loop->iteration }}</p>
                                <h3>{{ $step['title'] }}</h3>
                                <p>{{ $step['text'] }}</p>
                                <dl class="lp-roles">
                                    <div><dt><x-app-icon name="account"/>You</dt><dd>{{ $step['you'] }}</dd></div>
                                    <div><dt><x-app-icon name="dashboard"/>The office</dt><dd>{{ $step['office'] }}</dd></div>
                                    <div><dt><x-app-icon name="info"/>Good to know</dt><dd>{{ $step['tip'] }}</dd></div>
                                </dl>
                            </article>
                        @endforeach
                    </div>
                    <div class="rr-wiz">
                        <x-sea-scene layer="back"/>
                        <span class="rr-wiz-boat" aria-hidden="true"><x-sailboat/></span>
                        <x-sea-scene layer="front"/>
                        <ol class="rr-wiz-steps" data-lp-tablist aria-label="Steps of a request">
                            @foreach($page->steps() as $step)
                                <li @class(['is-current' => $loop->first])><a href="#step-{{ $loop->iteration }}" data-lp-tab><span class="rr-wiz-num" aria-hidden="true"><x-app-icon :name="$step['icon']"/></span><span class="rr-wiz-label">{{ $step['label'] }}</span></a></li>
                            @endforeach
                        </ol>
                    </div>
                </div>
            </div>
        </section>

        {{-- What to prepare: a checklist that only lives on this page --}}
        <section class="lp-section lp-coast" id="prepare" aria-labelledby="prepare-title">
            @include('partials.landing-tide')
            <div class="lp-container lp-prepare">
                <svg class="lp-sky-art lp-pencil" viewBox="0 0 300 130" aria-hidden="true" focusable="false">
                    <path class="lp-writing" d="M22 93q57-48 44-15t32-5q-12 24 37 15" stroke="currentColor" stroke-width="4" stroke-linecap="round" fill="none" pathLength="1"/>
                    <g class="lp-writing-tip">
                        <g transform="rotate(-32 135 88)">
                            <path fill="#f4c681" d="m135 88 28-14v28Z"/>
                            <path fill="#203a63" d="m135 88 12-6v12Z"/>
                            <path fill="#ffc349" d="M163 74h90v28h-90Z"/>
                            <path fill="#ffe39b" d="M163 74h90v10h-90Z"/>
                            <path fill="#22548d" d="M250 74h15a14 14 0 0 1 0 28h-15Z"/>
                            <path fill="#9ac8f9" d="M247 74h10v28h-10Z"/>
                        </g>
                    </g>
                    <path class="lp-glint" fill="#e9ac33" d="m122 19 4 10 10 4-10 4-4 10-4-10-10-4 10-4Zm112 49 3 8 8 3-8 3-3 8-3-8-8-3 8-3Z"/>
                </svg>
                <div>
                    <div class="lp-section-head" data-lp-reveal>
                        <p class="lp-eyebrow"><x-app-icon name="check-circle"/>Before you start</p>
                        <h2 id="prepare-title">What to prepare</h2>
                        <p>Tick what you already have. Nothing is saved or sent.</p>
                    </div>
                    <ul class="lp-checklist" data-lp-checklist>
                        @foreach($page->checklist() as $item)
                            <li data-lp-reveal style="--lp-delay: {{ $loop->index * 60 }}ms"><label class="u-spot"><input type="checkbox" autocomplete="off"><span class="lp-check" aria-hidden="true"><x-app-icon name="check"/></span><span class="lp-check-text"><b>{{ $item['title'] }}</b><small>{{ $item['text'] }}</small></span><x-app-icon :name="$item['icon']" class="lp-check-icon"/></label></li>
                        @endforeach
                    </ul>
                </div>
                <div class="lp-ready" data-lp-ready data-lp-reveal>
                    <div class="lp-ready-ring" aria-hidden="true">
                        <svg viewBox="0 0 200 200" focusable="false"><circle class="track" cx="100" cy="100" r="88"/><circle class="fill" cx="100" cy="100" r="88" pathLength="100"/></svg>
                        <x-certificate-art/>
                        <span class="lp-ready-stamp"><x-app-icon name="check"/></span>
                    </div>
                    <p class="lp-ready-count" role="status"><strong data-lp-ready-count>0 of {{ count($page->checklist()) }} ready</strong><span data-lp-ready-text data-start="Tick the things you have." data-some="Good start. Keep going." data-done="You are ready to request!">Tick the things you have.</span></p>
                    <a class="btn btn-primary btn-lg lp-arrow" href="{{ $page->signedIn() ? $page->startUrl() : route('register') }}">{{ $page->signedIn() ? 'Start now' : 'Register now' }}<x-app-icon name="arrow"/></a>
                </div>
            </div>
        </section>

        {{-- Request status --}}
        <section class="lp-section lp-surface-soft lp-coast" id="status" aria-labelledby="status-title">
            @include('partials.landing-tide')
            <div class="lp-container">
                <svg class="lp-sky-art lp-flight" viewBox="0 0 440 180" aria-hidden="true" focusable="false">
                    <g class="lp-drift" fill="currentColor" opacity=".32">
                        <path d="M76 55a13 13 0 0 1 13-14 23 23 0 0 1 45-1 15 15 0 0 1 17 15Z"/>
                        <path d="M334 148a14 14 0 0 1 16-15 23 23 0 0 1 44 3 13 13 0 0 1 17 12Z"/>
                    </g>
                    <path class="lp-trail" d="M8 110C47 165 155 161 160 103C165 53 86 86 137 123S246 132 305 82" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-dasharray="5 9"/>
                    <g class="lp-glide">
                        <path fill="#2865aa" d="M253 64 390 21 327 127 307 96 285 112 286 81Z"/>
                        <path fill="#fff" d="M260 65 385 24 287 80Z"/>
                        <path fill="#8bc9ff" d="M287 80 385 24 301 90 285 112Z"/>
                        <path fill="#f9c353" d="M301 90 390 21 327 127Z"/>
                        <path fill="#ffe7a2" d="M301 90 390 21 306 97Z"/>
                    </g>
                    <path class="lp-glint" fill="#f2ae32" d="m213 41 4 10 10 4-10 4-4 10-4-10-10-4 10-4Zm55 91 3 7 7 3-7 3-3 7-3-7-7-3 7-3Z"/>
                </svg>
                <div class="lp-section-head" data-lp-reveal>
                    <p class="lp-eyebrow"><x-app-icon name="clock"/>Follow your request</p>
                    <h2 id="status-title">What each status means</h2>
                    <p>Your request moves through these five statuses. You get a notification each time it changes.</p>
                </div>
                <div class="lp-track" data-lp-tabs data-lp-autoplay data-lp-reveal style="--step: 1">
                    <ol class="lp-track-stops" data-lp-tablist aria-label="Statuses of a request">
                        @foreach($page->statuses() as $item)
                            <li @class(['tone-'.$item['status']->value, 'is-current' => $loop->first])><a href="#status-{{ $loop->iteration }}" data-lp-tab><span class="lp-track-dot" aria-hidden="true"><x-app-icon :name="$item['icon']"/></span><span>{{ $item['status']->label() }}</span></a></li>
                        @endforeach
                    </ol>
                    <div class="lp-track-panels">
                        @foreach($page->statuses() as $item)
                            <article class="lp-track-panel tone-{{ $item['status']->value }}" id="status-{{ $loop->iteration }}" data-lp-panel>
                                <span class="lp-track-art" aria-hidden="true"><x-app-icon :name="$item['icon']"/></span>
                                <div><h3>{{ $item['status']->label() }}</h3><p>{{ $item['meaning'] }}</p></div>
                                <p class="lp-track-you"><x-app-icon name="account"/><span><b>What you do:</b> {{ $item['you'] }}</span></p>
                            </article>
                        @endforeach
                    </div>
                </div>
                <div class="lp-outcomes">
                    <p class="tone-rejected" data-lp-reveal><x-app-icon name="x-circle"/><span><strong>Rejected</strong> means the office could not approve the request and will explain why.</span></p>
                    <p class="tone-cancelled" data-lp-reveal style="--lp-delay: 70ms"><x-app-icon name="ban"/><span><strong>Cancelled</strong> means the request was withdrawn and will not be processed.</span></p>
                </div>
            </div>
        </section>

        {{-- QR pickup and IoT --}}
        <section class="lp-section lp-dark" id="qr-pickup" aria-labelledby="qr-title" data-ambient>
            <div class="lp-container lp-qr-layout">
                <div class="lp-qr-copy" data-lp-reveal>
                    <p class="lp-eyebrow"><x-app-icon name="qr"/>At the barangay hall</p>
                    <h2 id="qr-title">Pick up with a QR ticket</h2>
                    <p>Your QR ticket is issued when your request is approved. It holds a random code, not your personal details.</p>
                    <ol class="lp-qr-points">
                        <li data-lp-scan-step><span aria-hidden="true">1</span><div><b>Show your ticket</b>The office scans it with the ESP32-CAM scanner or the admin's camera.</div></li>
                        <li data-lp-scan-step><span aria-hidden="true">2</span><div><b>The system checks it</b>The ticket is matched with your request, then the admin records your arrival.</div></li>
                        <li data-lp-scan-step><span aria-hidden="true">3</span><div><b>Get your document</b>After any fee is paid at the office and the document is handed over, the request is marked Completed.</div></li>
                    </ol>
                    <button type="button" class="btn btn-light btn-lg" data-lp-scan-play hidden><x-app-icon name="refresh"/>Play the scan</button>
                </div>
                <div class="lp-scan" aria-hidden="true" data-lp-scan>
                    <div class="lp-phone">
                        <span class="lp-phone-notch"></span>
                        <b>QR ticket</b>
                        <div class="lp-phone-qr">@include('partials.landing-qr')<span class="lp-scanline"></span></div>
                        <small><x-app-icon name="lock"/>Random code only</small>
                    </div>
                    <div class="lp-scanner">
                        <span class="lp-scanner-beam"></span>
                        <span class="lp-scanner-lens"></span>
                        <small>ESP32-CAM</small>
                        <span class="lp-scanner-light"></span>
                        <div class="lp-verified"><x-app-icon name="check"/>Verified</div>
                    </div>
                </div>
            </div>
            <div class="lp-dark-sea" aria-hidden="true"><x-sea-scene layer="back"/><x-sea-scene layer="front"/></div>
        </section>

        {{-- Good to know --}}
        <section class="lp-section lp-coast" id="good-to-know" aria-labelledby="know-title">
            @include('partials.landing-tide')
            <div class="lp-container">
                <svg class="lp-sky-art lp-compass" viewBox="0 0 400 170" aria-hidden="true" focusable="false">
                    <g fill="none" stroke="currentColor" stroke-linecap="round" stroke-width="2">
                        <path class="lp-trail" d="M5 76C90 0 144 166 246 109S331 55 397 87" stroke-dasharray="4 10"/>
                        <circle cx="240" cy="86" r="78" opacity=".3"/>
                        <circle cx="240" cy="86" r="67" fill="#ffd06c" stroke="#edaf43" stroke-width="3"/>
                        <circle cx="240" cy="86" r="57" fill="#f7fcff" stroke="#275487" stroke-width="6"/>
                        <circle cx="240" cy="86" r="46" stroke="#6991bc" stroke-width="5" pathLength="48" stroke-dasharray=".05 .95"/>
                    </g>
                    <path fill="#c5e0f4" d="m240 45 7 34 34 7-34 7-7 34-7-34-34-7 34-7Z"/>
                    <g class="lp-needle">
                        <path fill="#25528f" d="m240 42 12 44-12 44-12-44Z"/>
                        <path fill="#e99a25" d="m240 42 12 44h-24Z"/>
                        <path fill="#fff" opacity=".38" d="m240 42-12 44 12 44Z"/>
                        <circle cx="240" cy="86" r="7" fill="#ffcc5c" stroke="#fff" stroke-width="3"/>
                    </g>
                    <path class="lp-glint" fill="#e9ae38" d="m126 38 4 11 11 4-11 4-4 11-4-11-11-4 11-4Zm224 65 3 9 9 3-9 3-3 9-3-9-9-3 9-3Z"/>
                </svg>
                <div class="lp-section-head" data-lp-reveal>
                    <p class="lp-eyebrow"><x-app-icon name="info"/>Good to know</p>
                    <h2 id="know-title">Important things to remember</h2>
                </div>
                <ul class="lp-know">
                    @foreach($page->goodToKnow() as $item)
                        <li class="u-spot" data-lp-reveal style="--lp-delay: {{ $loop->index % 3 * 70 }}ms"><span class="lp-know-icon" aria-hidden="true"><x-app-icon :name="$item['icon']"/></span><h3>{{ $item['title'] }}</h3><p>{{ $item['text'] }}</p></li>
                    @endforeach
                </ul>
            </div>
        </section>

        {{-- FAQ --}}
        <section class="lp-section lp-surface-soft lp-coast" id="faq" aria-labelledby="faq-title">
            @include('partials.landing-tide')
            <div class="lp-container lp-faq-layout">
                <div class="lp-faq-side">
                    <div class="lp-section-head" data-lp-reveal>
                        <p class="lp-eyebrow"><x-app-icon name="chat"/>Questions</p>
                        <h2 id="faq-title">Frequently asked questions</h2>
                        <p>Short answers about accounts, requests, payment and pickup.</p>
                    </div>
                    <div class="lp-topics" role="group" aria-label="Show questions about" data-lp-topics hidden>
                        <button type="button" aria-pressed="true" data-topic="">All</button>
                        @foreach($page->faqTopics() as $topic => $label)<button type="button" aria-pressed="false" data-topic="{{ $topic }}">{{ $label }}</button>@endforeach
                    </div>
                    @include('partials.landing-beacon')
                </div>
                <div class="accordion lp-faq" id="faq-list">
                    @foreach($page->faqs() as $item)
                        <div class="accordion-item u-spot" data-topic="{{ $item['topic'] }}">
                            <h3 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faq-{{ $loop->iteration }}" aria-expanded="false" aria-controls="faq-{{ $loop->iteration }}">{{ $item['question'] }}</button></h3>
                            <div id="faq-{{ $loop->iteration }}" class="accordion-collapse collapse" data-bs-parent="#faq-list"><div class="accordion-body">{{ $item['answer'] }}</div></div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- Final call to action: the boat arrives at the barangay hall --}}
        <section class="lp-cta" aria-labelledby="cta-title" data-ambient>
            <div class="lp-container lp-cta-copy" data-lp-reveal>
                <h2 id="cta-title">{{ $page->signedIn() ? 'Continue in your account.' : 'Ready to request a document?' }}</h2>
                <p>{{ $page->signedIn() ? 'See your requests, statuses and QR tickets.' : 'Create a free Resident account to get started.' }}</p>
                <div class="lp-actions">
                    @if($page->signedIn())
                        <a class="btn btn-light btn-lg lp-arrow" href="{{ $page->entryUrl() }}">{{ $page->entryLabel() }}<x-app-icon name="arrow"/></a>
                        <a class="btn btn-outline-light btn-lg" href="{{ $page->requestsUrl() }}">{{ $page->requestsLabel() }}</a>
                    @else
                        <a class="btn btn-light btn-lg lp-arrow" href="{{ route('register') }}">Register<x-app-icon name="arrow"/></a>
                        <a class="btn btn-outline-light btn-lg" href="{{ $page->startUrl() }}">Request a Document</a>
                    @endif
                </div>
            </div>
            <div class="lp-bay" aria-hidden="true"><x-sea-scene layer="back"/>@include('partials.landing-shore')<span class="lp-boat"><x-sailboat/></span><x-sea-scene layer="front"/></div>
        </section>
    </main>

    <footer class="lp-footer" id="contact">
        <div class="lp-container lp-footer-grid">
            <div class="lp-footer-brand">
                <a class="lp-brand" href="{{ route('home') }}"><x-brand-mark/><span><strong>Smart<span class="sb-wordmark-gold">Barangay</span></strong><small>Barangay Calayo &middot; Nasugbu, Batangas</small></span></a>
                <p>Document reservations for the residents of Barangay Calayo.</p>
                <p class="lp-footer-place"><x-app-icon name="pin"/><span>Claim documents at the Barangay Calayo hall, Nasugbu, Batangas.</span></p>
            </div>
            <nav aria-label="Page sections">
                <h2>On this page</h2>
                <ul>@foreach($page::NAV as $anchor => $label)<li><a href="#{{ $anchor }}">{{ $label }}</a></li>@endforeach</ul>
            </nav>
            <nav aria-label="Account">
                <h2>Account</h2>
                <ul>
                    @if($page->signedIn())
                        <li><a href="{{ $page->entryUrl() }}">{{ $page->entryLabel() }}</a></li>
                        <li><a href="{{ $page->requestsUrl() }}">{{ $page->requestsLabel() }}</a></li>
                    @else
                        <li><a href="{{ route('login') }}">Sign In</a></li>
                        <li><a href="{{ route('register') }}">Register</a></li>
                    @endif
                    <li><a href="{{ route('privacy') }}">Privacy Notice</a></li>
                </ul>
            </nav>
        </div>
        <div class="lp-container lp-footer-bottom">
            <small>&copy; {{ now()->year }} SmartBarangay</small>
            <a class="lp-top" href="#main-content">Back to top <span aria-hidden="true">&uarr;</span></a>
        </div>
    </footer>
</div>
@endsection

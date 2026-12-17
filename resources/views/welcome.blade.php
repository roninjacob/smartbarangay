@extends('layouts.app')
@section('title', 'Request barangay documents online')
@section('content')
{{-- Public landing page: the bay of Calayo, the services, the voyage of a request, what to prepare and the QR pickup.
     Words, links and rules come from LandingPresenter; landing.js adds the boat, the tabs and the checklist, and without
     it everything is simply shown. --}}
<div class="landing" data-landing>
    <header class="lp-header" data-lp-header>
        <nav class="navbar navbar-expand-lg lp-bar" aria-label="Public navigation">
            <a class="lp-brand" href="{{ route('home') }}"><x-brand-mark/><span><strong>Smart<span class="sb-wordmark-gold">Barangay</span></strong><small>Barangay Calayo &middot; Nasugbu, Batangas</small></span></a>
            <x-theme-toggle class="lp-theme" />
            <button class="navbar-toggler lp-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#public-nav" aria-controls="public-nav" aria-expanded="false" aria-label="Toggle public navigation"><x-app-icon name="menu"/></button>
            <div class="collapse navbar-collapse" id="public-nav">
                <ul class="navbar-nav lp-nav-links">
                    @foreach($page::NAV as $anchor => $label)<li class="nav-item"><a class="nav-link" href="#{{ $anchor }}" data-lp-nav="{{ $anchor }}">{{ $label }}</a></li>@endforeach
                </ul>
                <div class="lp-nav-actions">
                    @if($page->signedIn())
                        <a class="btn btn-primary" href="{{ $page->entryUrl() }}">{{ $page->entryLabel() }}</a>
                    @else
                        <a class="btn btn-ghost" href="{{ route('login') }}">Sign In</a>
                        <a class="btn btn-primary" href="{{ route('register') }}">Register</a>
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
        <section class="lp-section" id="services" aria-labelledby="services-title">
            <div class="lp-container">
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
        <section class="lp-section lp-surface-soft" id="how-it-works" aria-labelledby="how-title">
            <div class="lp-container">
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
        <section class="lp-section" id="prepare" aria-labelledby="prepare-title">
            <div class="lp-container lp-prepare">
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
        <section class="lp-section lp-surface-soft" id="status" aria-labelledby="status-title">
            <div class="lp-container">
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
        <section class="lp-section" id="good-to-know" aria-labelledby="know-title">
            <div class="lp-container">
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
        <section class="lp-section lp-surface-soft" id="faq" aria-labelledby="faq-title">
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

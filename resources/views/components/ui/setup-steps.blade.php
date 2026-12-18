@props(['setup'])
{{--
    Guided "Service setup": apat na step ng isang service, existing page bawat isa. May check ang tapos,
    naka-mark para sa screen readers ang kasalukuyan, at step 1 lang ang mabubuksan ng bagong service hangga't
    hindi naka-save.
--}}
<nav {{ $attributes->class(['sv-steps']) }} aria-label="Service setup steps" data-setup-steps data-setup-current="{{ $setup->current }}">
    <svg class="sv-coast" viewBox="0 0 460 118" aria-hidden="true" focusable="false">
        <circle cx="334" cy="52" r="39" fill="#ffd574" opacity=".15"/>
        <circle cx="334" cy="52" r="27" fill="#ffd574"/>
        <path d="M0 101 78 64 112 80 180 39 306 97 395 42 460 71V118H0Z" fill="#578fb8"/>
        <path d="M0 112 145 75 219 98 281 78 346 91 460 60V118H0Z" fill="#386b9c"/>
        <g class="sv-boat">
            <path d="M225 38V82M223 42 195 75H223Z" stroke="white" fill="white" stroke-width="2"/>
            <path d="M230 48 253 75H230Z" fill="#ffcd61"/>
            <path d="M190 81H258L248 92H200Z" fill="#fff"/>
        </g>
        <path d="M0 95Q28 83 56 95T112 95T168 95T224 95T280 95T336 95T392 95T448 95T504 95V118H0Z" fill="#64cbe4" opacity=".7"/>
        <path d="M0 104Q28 92 56 104T112 104T168 104T224 104T280 104T336 104T392 104T448 104T504 104" stroke="#bce8ff" stroke-width="2" fill="none"/>
    </svg>
    <div class="sv-steps-head">
        <div class="min-w-0">
            <p class="sv-steps-kicker">{{ $setup->stepLabel() }}</p>
            <p class="sv-steps-name">{{ $setup->title() }}</p>
        </div>
        @if($setup->service())
            <x-ui.badge :tone="$setup->ready() ? 'ok' : 'warn'" :icon="$setup->ready() ? 'check' : 'alert'" data-setup-readiness>{{ $setup->readinessLabel() }}</x-ui.badge>
        @endif
    </div>
    <div class="sv-track" aria-hidden="true"><span style="width: {{ $setup->current * 25 }}%"></span></div>
    <ol class="sv-steps-list">
        @foreach($setup->steps() as $step)
            <li @class(['sv-step', 'is-'.$step['state']])>
                @if($step['url'] && ! $step['current'])
                    <a class="sv-step-link" href="{{ $step['url'] }}">
                @else
                    <span class="sv-step-link" @if($step['current']) aria-current="step" @endif>
                @endif
                    <span class="sv-step-num" aria-hidden="true">@if($step['state'] === 'done')<x-app-icon name="check"/>@else{{ $step['number'] }}@endif</span>
                    <span class="sv-step-label">{{ $step['label'] }}@if($step['state'] === 'done')<span class="visually-hidden"> (done)</span>@elseif($step['current'])<span class="visually-hidden"> (current step)</span>@endif</span>
                @if($step['url'] && ! $step['current'])</a>@else</span>@endif
            </li>
        @endforeach
    </ol>
</nav>

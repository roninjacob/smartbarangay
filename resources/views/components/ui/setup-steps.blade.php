@props(['setup'])
{{--
    Guided "Service setup": apat na step ng isang service, existing page bawat isa. May check ang tapos,
    naka-mark para sa screen readers ang kasalukuyan, at step 1 lang ang mabubuksan ng bagong service hangga't
    hindi naka-save.
--}}
<nav {{ $attributes->class(['sv-steps']) }} aria-label="Service setup steps" data-setup-steps data-setup-current="{{ $setup->current }}">
    <div class="sv-steps-head">
        <div class="min-w-0">
            <p class="sv-steps-kicker">{{ $setup->stepLabel() }}</p>
            <p class="sv-steps-name">{{ $setup->title() }}</p>
        </div>
        @if($setup->service())
            <x-ui.badge :tone="$setup->ready() ? 'ok' : 'warn'" :icon="$setup->ready() ? 'check' : 'alert'" data-setup-readiness>{{ $setup->readinessLabel() }}</x-ui.badge>
        @endif
    </div>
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

{{-- Pickup checklist (Ready for Pickup only), drawn like the mockup's .steps: Done, Next, Available or Locked, each
     with an icon and a word, never colour alone. Steps come from ReservationDetailPresenter, which uses the same
     server rules (check-in, payment, certificate and completion); every enabled link only leads to an existing
     form that the server re-checks. --}}
<ol class="rq-steps" aria-label="Pickup checklist" data-pickup-checklist>
    @foreach($detail->pickupSteps() as $i => $step)
        <li class="rq-step is-{{ $step['state'] }}" data-step="{{ $i + 1 }}" data-state="{{ $step['state'] }}" @if($step['state'] === 'next') aria-current="step" @endif>
            <span class="rq-step-n" aria-hidden="true">@if($step['state'] === 'done')<x-app-icon name="check"/>@elseif($step['state'] === 'locked')<x-app-icon name="lock"/>@else{{ $i + 1 }}@endif</span>
            <div class="rq-step-body">
                <b>{{ $i + 1 }}. {{ $step['title'] }}</b>
                @isset($step['note'])<small>{{ $step['note'] }}</small>@endisset
                @isset($step['action'])
                    @if($step['state'] === 'locked')
                        <small>{{ $step['reason'] }}@if($step['link'] ?? null) <a href="{{ $step['link']['href'] }}">{{ $step['link']['label'] }}</a>@endif</small>
                    @elseif($step['action']['print'] ?? false)
                        @include('admin.reservations.print-now', ['class' => 'rq-step-action', 'label' => $step['action']['label'], 'button' => $step['state'] === 'next' ? 'btn-sm btn-primary' : 'btn-sm btn-secondary'])
                    @else
                        <a @class(['btn btn-sm rq-step-action', 'btn-primary' => $step['state'] === 'next', 'btn-secondary' => $step['state'] !== 'next']) href="{{ $step['action']['href'] }}">{{ $step['action']['label'] }}</a>
                    @endif
                @endisset
            </div>
            <span class="rq-step-state">
                <x-app-icon :name="match($step['state']) { 'done' => 'check', 'next' => 'arrow', 'waiting' => 'clock', default => 'lock' }"/>
                {{ match($step['state']) { 'done' => 'Done', 'next' => 'Next', 'waiting' => 'Available', default => 'Locked' } }}
            </span>
        </li>
    @endforeach
</ol>

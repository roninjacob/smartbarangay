{{--
    "Will you come?" ($plan: PickupPlanPresenter). Isang tanong o sagot lang; hindi nito kina-cancel ang
    request.
--}}
@if($plan->state())
<section id="pickup-plan" class="ui-card u-spot rr-plan {{ $plan->tone() }}" aria-labelledby="pickup-plan-heading" data-pickup-plan="{{ $plan->state() }}" data-reveal>
    <span class="rr-plan-icon" aria-hidden="true"><x-app-icon :name="$plan->icon()"/></span>
    <div class="rr-plan-body">
        <h2 id="pickup-plan-heading">{{ $plan->title() }}</h2>
        <p>{{ $plan->text() }}</p>
        @error('pickup')<p class="alert alert-danger" role="alert">{{ $message }}</p>@enderror
        @if($plan->state() === 'ask')
            <form class="rr-plan-actions" method="POST" action="{{ route('resident.reservations.pickup.answer', $reservation) }}">
                @csrf
                <button @class(['btn', 'btn-primary' => ! $plan->suggests('no'), 'btn-secondary' => $plan->suggests('no'), 'is-suggested' => $plan->suggests('yes')]) type="submit" name="coming" value="1"><x-app-icon name="check"/>I'll be there</button>
                <button @class(['btn', 'btn-primary is-suggested' => $plan->suggests('no'), 'btn-secondary' => ! $plan->suggests('no')]) type="submit" name="coming" value="0">I can't make it</button>
            </form>
        @elseif($plan->state() === 'confirmed' && $plan->until())
            <form class="rr-plan-actions" method="POST" action="{{ route('resident.reservations.pickup.answer', $reservation) }}">@csrf<button @class(['btn btn-sm btn-ghost', 'is-suggested' => $plan->suggests('no')]) type="submit" name="coming" value="0">I can't make it anymore</button></form>
        @elseif(in_array($plan->state(), ['options', 'choose_again'], true))
            <div class="rr-plan-options">
                <div class="rr-plan-option is-main">
                    <b><x-app-icon name="calendar"/>I'll pick it up on another day</b>
                    @if($plan->canChooseDay() && $plan->days() !== [])
                        <form method="POST" action="{{ route('resident.reservations.pickup.day', $reservation) }}">
                            @csrf
                            <label class="form-label" for="pickup-date">Choose an open office day</label>
                            <select class="form-select" id="pickup-date" name="pickup_date" required><option value="">Choose a day</option>@foreach($plan->days() as $day)<option value="{{ $day['value'] }}" @selected(old('pickup_date') === $day['value'])>{{ $day['label'] }}</option>@endforeach</select>
                            @error('pickup_date')<p class="text-danger mb-0" role="alert">{{ $message }}</p>@enderror
                            <button class="btn btn-primary" type="submit" data-saving-label="Saving…">Save this day</button>
                            <p class="form-text mb-0">You can change the day once.</p>
                        </form>
                    @else
                        <p class="app-note mb-0">No open office day is listed yet. Please message the office.</p>
                    @endif
                </div>
                <a class="rr-plan-option" href="#messages"><b><x-app-icon name="mail"/>Message the office</b><span>Ask a question or explain.</span></a>
                <a class="rr-plan-option" href="#followup-heading"><b><x-app-icon name="x-circle"/>Cancel my request</b><span>The office will confirm it.</span></a>
            </div>
            @if($plan->state() === 'options')
                <form class="rr-plan-actions" method="POST" action="{{ route('resident.reservations.pickup.answer', $reservation) }}">@csrf<button class="btn btn-sm btn-ghost" type="submit" name="coming" value="1"><x-app-icon name="refresh"/>I can come after all</button></form>
            @endif
        @elseif($plan->state() === 'closed')
            <div class="rr-plan-actions"><a class="btn btn-secondary" href="#messages"><x-app-icon name="mail"/>Message the office</a></div>
        @endif
        @if($plan->until() && in_array($plan->state(), ['ask', 'confirmed', 'options'], true))<p class="app-note mb-0">You can change your answer until {{ $plan->until() }}.</p>@endif
    </div>
</section>
@endif

@props(['status', 'compact' => false])
@php
    use App\Enums\ReservationStatus;

    $flow = [ReservationStatus::Pending, ReservationStatus::UnderReview, ReservationStatus::Approved, ReservationStatus::ReadyForPickup, ReservationStatus::Completed];
    $terminal = in_array($status, [ReservationStatus::Rejected, ReservationStatus::Cancelled], true);
    $currentIndex = $terminal ? -1 : array_search($status, $flow, true);
@endphp
@if($compact)
    {{-- Five-step progress bar (the phone home's .mini-steps), with the step in words. --}}
    <div {{ $attributes->class(['sb-progress', 'is-terminal' => $terminal]) }}>
        <span class="sb-progress-bar" aria-hidden="true">@foreach($flow as $step)<span @class(['is-on' => ! $terminal && $loop->index <= $currentIndex])></span>@endforeach</span>
        <span class="sb-progress-text">{{ $terminal ? $status->label() : 'Step '.($currentIndex + 1).' of 5 · '.$status->label() }}</span>
    </div>
@else
    {{-- Status timeline (mockup .tl): done steps get a tick, the current one is solid, the rest are dashed. Each
         step also says its state in words for screen readers. Rejected and Cancelled end the timeline. --}}
    <ol {{ $attributes->class(['sb-tl', 'is-terminal' => $terminal]) }} aria-label="Request progress">
        @if($terminal)
            <li class="is-current is-stopped">
                <span class="sb-tl-dot" aria-hidden="true"><x-app-icon :name="$status === ReservationStatus::Rejected ? 'close' : 'ban'"/></span>
                <div><b>{{ $status->label() }}</b> <span class="visually-hidden">(final status)</span><small>{{ $status === ReservationStatus::Rejected ? 'This request was not approved.' : 'This request was cancelled and will not be processed.' }}</small></div>
            </li>
        @else
            @foreach($flow as $step)
                @php($state = $loop->index < $currentIndex ? 'is-done' : ($loop->index === $currentIndex ? 'is-current' : 'is-todo'))
                <li class="{{ $state }}" @if($state === 'is-current') aria-current="step" @endif>
                    <span class="sb-tl-dot" aria-hidden="true">@if($state === 'is-done')<x-app-icon name="check"/>@elseif($state === 'is-current')<x-app-icon :name="match($step) { ReservationStatus::Pending => 'clock', ReservationStatus::UnderReview => 'search', ReservationStatus::Approved => 'check', ReservationStatus::ReadyForPickup => 'bag', default => 'check-circle' }"/>@endif</span>
                    <div><b>@if($state === 'is-current')<span class="visually-hidden">Current status: </span>@endif{{ $step->label() }}</b> <span class="visually-hidden">({{ ['is-done' => 'done', 'is-current' => 'current status', 'is-todo' => 'not yet'][$state] }})</span><small>{{ ['is-done' => 'Done', 'is-current' => 'Current status', 'is-todo' => 'Not yet'][$state] }}</small></div>
                </li>
            @endforeach
        @endif
    </ol>
@endif

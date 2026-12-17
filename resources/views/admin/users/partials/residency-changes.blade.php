{{-- "What changed" since the last approval, correction request or rejection, with the resident's note. --}}
@if($residency->showsChanges())
    <section class="rd-changes" aria-labelledby="residency-changes-panel" data-residency-changes>
        <h3 id="residency-changes-panel">{{ $residency->changesTitle() }}</h3>
        @if($residency->requestedFields() !== [])<p class="rd-asked"><strong>You asked to correct:</strong> {{ implode(', ', $residency->requestedFields()) }}</p>@endif
        @if($residency->officeMessage())<p class="rd-asked"><strong>Office message:</strong> {{ $residency->officeMessage() }}</p>@endif
        @if($residency->changes() === [])
            <p class="sb-notice-reason">{{ $residency->noChangesText() }}</p>
        @else
            <ul class="sb-notice-fields rd-diff" aria-label="Changed fields">
                @foreach($residency->changes() as $change)
                    <li><strong>{{ $change['label'] }}:</strong> {{ $change['old'] }} → <b class="rd-new">{{ $change['new'] }}</b></li>
                @endforeach
            </ul>
        @endif
        @if($residency->residentNote())<p class="rd-note"><strong>Note from the resident</strong>{{ $residency->residentNote() }}</p>@endif
    </section>
@endif

{{--
    Nasa loob ng confirm dialog bago isara ang araw na may bookings (impact-confirm.js). $impact:
    ClosedDayImpactPresenter.
--}}
<div class="oh-impact" data-impact-revision="{{ $revision }}" data-impact-title="{{ $impact->title() }}" data-impact-text="{{ $impact->text() }}" data-impact-action="{{ $impact->action() }}" data-impact-tone="danger">
    @if($impact->cancelled() !== [])
        <h3 class="oh-impact-heading is-danger"><x-app-icon name="x-circle"/>Will be cancelled<x-ui.badge tone="danger">{{ count($impact->cancelled()) }}</x-ui.badge></h3>
        <ul class="oh-impact-days" tabindex="0" aria-label="Will be cancelled" data-impact-cancelled>
            @foreach($impact->cancelled() as $row)
                <li><span class="app-avatar" aria-hidden="true">{{ $row['initials'] }}</span><span class="min-w-0"><b class="text-break">{{ $row['name'] }}</b><small class="text-break">{{ $row['detail'] }}</small></span></li>
            @endforeach
        </ul>
    @endif
    @if($impact->kept() !== [])
        <h3 class="oh-impact-heading"><x-app-icon name="alert"/>Not cancelled — handle manually<x-ui.badge tone="warn">{{ count($impact->kept()) }}</x-ui.badge></h3>
        <ul class="oh-impact-days" tabindex="0" aria-label="Not cancelled, handle manually" data-impact-kept>
            @foreach($impact->kept() as $row)
                <li><span class="app-avatar" aria-hidden="true">{{ $row['initials'] }}</span><span class="min-w-0"><b class="text-break">{{ $row['name'] }}</b><small class="text-break">{{ $row['detail'] }}</small></span><x-ui.badge tone="warn">{{ $row['why'] }}</x-ui.badge></li>
            @endforeach
        </ul>
        <p class="oh-impact-note">These will be listed in Needs action on this page.</p>
    @endif
</div>

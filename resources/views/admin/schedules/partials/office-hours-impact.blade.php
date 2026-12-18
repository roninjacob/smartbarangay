{{--
    Nasa loob ng confirm dialog bago i-save ang office hours (impact-confirm.js). $impact:
    OfficeHoursImpactPresenter.
--}}
<div class="oh-impact" data-impact-title="{{ $impact->title() }}" data-impact-text="{{ $impact->text() }}" data-impact-action="Save office hours" data-impact-tone="primary" data-locked-days="{{ $impact->lockedDays() }}">
    @if($impact->times() !== [])
        <ul class="oh-impact-times" aria-label="New times">
            @foreach($impact->times() as $time)
                <li><b>{{ $time['name'] }}</b><span><s>{{ $time['old'] }}</s> <x-app-icon name="arrow"/><span class="visually-hidden">changes to</span> <strong>{{ $time['new'] }}</strong></span></li>
            @endforeach
        </ul>
    @endif
    <h3 class="oh-impact-heading"><x-app-icon name="lock"/>Stay on with their old times<x-ui.badge tone="warn">{{ count($impact->locked()) }}</x-ui.badge></h3>
    <ul class="oh-impact-days" tabindex="0" aria-label="Stay on with their old times">
        @foreach($impact->locked() as $row)
            <li><span class="app-avatar" aria-hidden="true"><x-app-icon name="calendar"/></span><span class="min-w-0"><b>{{ $row['date'] }}</b><small>{{ $row['session'] }}</small></span><x-ui.badge tone="info">{{ $row['booked'] }}</x-ui.badge></li>
        @endforeach
    </ul>
    <p class="oh-impact-note">{{ $impact->note() }}</p>
</div>

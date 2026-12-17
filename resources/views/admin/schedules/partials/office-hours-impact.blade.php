{{-- Shown inside the confirm dialog before office hours are saved (office-hours-impact.js). $impact: OfficeHoursImpactPresenter. --}}
<div class="oh-impact" data-impact-title="{{ $impact->title() }}" data-impact-text="{{ $impact->text() }}" data-locked-days="{{ $impact->lockedDays() }}">
    @if($impact->times() !== [])
        <ul class="oh-impact-times" aria-label="New times">
            @foreach($impact->times() as $time)
                <li><b>{{ $time['name'] }}</b><span><s>{{ $time['old'] }}</s> <x-app-icon name="arrow"/><span class="visually-hidden">changes to</span> <strong>{{ $time['new'] }}</strong></span></li>
            @endforeach
        </ul>
    @endif
    <h3 class="oh-impact-heading"><x-app-icon name="lock"/>Stay on with their old times</h3>
    <ul class="oh-impact-days" tabindex="0" aria-label="Stay on with their old times">
        @foreach($impact->locked() as $row)
            <li><span><b>{{ $row['date'] }}</b><small>{{ $row['session'] }}</small></span><strong>{{ $row['booked'] }}</strong></li>
        @endforeach
    </ul>
    <p class="oh-impact-note">{{ $impact->note() }}</p>
</div>

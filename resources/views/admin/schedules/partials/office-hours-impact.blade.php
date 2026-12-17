{{-- Shown inside the confirm dialog before office hours are saved (office-hours-impact.js). $impact: OfficeHoursImpactPresenter. --}}
<div class="oh-impact" data-impact-title="{{ $impact->title() }}" data-impact-text="{{ $impact->text() }}" data-locked-days="{{ $impact->lockedDays() }}">
    @if($impact->times() !== [])
        <ul class="oh-impact-times" aria-label="New times">
            @foreach($impact->times() as $time)
                <li><b>{{ $time['name'] }}</b><span><s>{{ $time['old'] }}</s> <x-app-icon name="arrow"/><span class="visually-hidden">changes to</span> <strong>{{ $time['new'] }}</strong></span></li>
            @endforeach
        </ul>
    @endif
    @foreach(['lock' => ['Keep their old times', $impact->locked()], 'ban' => ['Will be turned off', $impact->turnedOff()]] as $icon => [$heading, $rows])
        @if($rows !== [])
            <h3 class="oh-impact-heading"><x-app-icon :name="$icon"/>{{ $heading }}</h3>
            <ul class="oh-impact-days" tabindex="0" aria-label="{{ $heading }}">
                @foreach($rows as $row)
                    <li><span><b>{{ $row['date'] }}</b><small>{{ $row['session'] }}</small></span><strong>{{ $row['booked'] }}</strong></li>
                @endforeach
            </ul>
            @if($icon === 'ban')<p class="oh-impact-note">These requests are kept and listed under Needs action. The residents are notified.</p>@endif
        @endif
    @endforeach
    <p class="oh-impact-note">All other days will use the new times.</p>
</div>

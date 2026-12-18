{{--
    Important updates na hindi pa na-acknowledge ng resident ($importantNotices, NotificationFeedPresenter
    items). Isang beses lumalabas: "Got it", Esc at close button ang nag-a-acknowledge (attention-popup.js);
    kapag binuksan ang isa, acknowledged din ito. Nasa notification history pa rin sila.
--}}
@if($importantNotices !== [])
    <div class="modal fade sb-attention-modal" id="resident-notices" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="resident-notices-title" data-attention-popup>
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="sb-attention-hero scene-sky">
                    <x-ui.sky-light class="sb-attention-sky"/>
                    <span class="sb-attention-hero-icon" aria-hidden="true"><x-app-icon name="bell"/></span>
                    <div class="min-w-0">
                        <h2 class="sb-attention-hero-title" id="resident-notices-title">{{ count($importantNotices) === 1 ? 'Important update' : count($importantNotices).' important updates' }}</h2>
                        <p class="sb-attention-hero-sub">From the Barangay Calayo office.</p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-0">
                    <ul class="sb-attention-list">
                        @foreach($importantNotices as $notice)
                            <li>
                                <x-ui.notice severity="action" :icon="$notice['icon']" :title="$notice['title']" :reason="$notice['message']" data-important-notice="{{ $notice['id'] }}">
                                    @if($notice['fields'] !== [])<p class="sb-notice-reason"><strong>Please correct:</strong> {{ implode(', ', $notice['fields']) }}</p>@endif
                                    @if($notice['officeMessage'])<p class="sb-office-message"><strong>Message from the office</strong>{{ $notice['officeMessage'] }}</p>@endif
                                    @foreach($notice['bookAgain'] as $link)<a class="btn btn-primary btn-sm" href="{{ $link['url'] }}" data-book-again>{{ $link['label'] }}<x-app-icon name="arrow"/></a>@endforeach
                                    @if($notice['askComing'])
                                        <form class="sb-ask" method="POST" action="{{ $notice['askComing'] }}">@csrf<button class="btn btn-sm btn-primary" type="submit" name="coming" value="1"><x-app-icon name="check"/>I'll be there</button><button class="btn btn-sm btn-secondary" type="submit" name="coming" value="0">I can't make it</button></form>
                                    @else
                                    <form method="POST" action="{{ $notice['openUrl'] }}">@csrf<button type="submit" @class(['btn btn-sm', 'btn-primary' => $notice['bookAgain'] === [], 'btn-secondary' => $notice['bookAgain'] !== []])>{{ $notice['openLabel'] }}<x-app-icon name="arrow"/></button></form>
                                    @endif
                                </x-ui.notice>
                            </li>
                        @endforeach
                    </ul>
                </div>
                <form class="sb-attention-foot" method="POST" action="{{ route('resident.notifications.acknowledge') }}" data-acknowledge-notices>
                    @csrf
                    @foreach($importantNotices as $notice)<input type="hidden" name="ids[]" value="{{ $notice['id'] }}">@endforeach
                    <span class="app-note">You can read this again in Notifications.</span>
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><x-app-icon name="check"/>Got it</button>
                </form>
            </div>
        </div>
    </div>
@endif

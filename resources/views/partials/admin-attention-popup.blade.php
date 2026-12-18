{{--
    Isang beses bawat session, sa unang admin page pagkatapos mag-sign in, kapag may urgent o action items
    (AttentionComposer; hindi sa QR verification, IoT dashboard o IoT scanner pages). Naka-order ayon sa
    severity; bawat isa may bilang, title, maikling reason at isang action. Isinasara lang ng "Remind me
    later"; nasa dashboard panel pa rin ang listahan.
--}}
@if($attentionPopupItems !== [])
    <div class="modal fade sb-attention-modal" id="attention-popup" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="attention-popup-title" aria-describedby="attention-popup-sub" data-attention-popup>
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="sb-attention-hero scene-sky">
                    <x-ui.sky-light class="sb-attention-sky"/>
                    <span class="sb-attention-hero-icon" aria-hidden="true"><x-app-icon name="bell"/></span>
                    <div class="min-w-0">
                        <h2 class="sb-attention-hero-title" id="attention-popup-title">Needs your attention</h2>
                        <p class="sb-attention-hero-sub" id="attention-popup-sub">{{ count($attentionPopupItems) === 1 ? 'One thing is waiting for you.' : count($attentionPopupItems).' things are waiting for you.' }} Start from the top.</p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <ol class="sb-attention-list">
                    @foreach($attentionPopupItems as $item)
                        <li><x-ui.notice class="is-compact" :severity="$item->severity" :icon="$item->icon" :title="$item->label" :count="$item->showCount ? $item->count : null" :reason="$item->reason" :href="$item->url" :action="$item->action"/></li>
                    @endforeach
                </ol>
                <div class="sb-attention-foot">
                    <button type="button" class="btn btn-ghost" data-bs-dismiss="modal"><x-app-icon name="clock"/>Remind me later</button>
                    <a class="btn btn-primary" href="{{ route('admin.home') }}">Go to dashboard<x-app-icon name="arrow"/></a>
                </div>
            </div>
        </div>
    </div>
@endif

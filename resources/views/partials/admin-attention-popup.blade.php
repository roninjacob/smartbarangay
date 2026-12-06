{{-- Shown once per session, on the first admin page after sign-in, when urgent or action items exist (AttentionComposer). --}}
@if($attentionPopupItems !== [])
    <div class="modal fade sb-attention-modal" id="attention-popup" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="attention-popup-title" data-attention-popup>
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title h5" id="attention-popup-title">Needs your attention</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <ul class="sb-attention-list list-unstyled mb-0">
                        @foreach($attentionPopupItems as $item)
                            <li><x-ui.notice class="is-compact" :severity="$item->severity" :icon="$item->icon" :title="$item->label" :count="$item->showCount ? $item->count : null" :reason="$item->reason" :href="$item->url" :action="$item->action"/></li>
                        @endforeach
                    </ul>
                </div>
                <div class="modal-footer">
                    <a class="btn btn-primary" href="{{ route('admin.home') }}">Go to dashboard</a>
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
@endif

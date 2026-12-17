<h3 class="rv-subheading">Submitted requirement files</h3>
@if($reservation->attachments->isEmpty())
    <x-ui.nothing icon="document">No requirement files were submitted through the upload workflow. Older reservations are preserved.</x-ui.nothing>
@else
    <div class="rv-files">
        @foreach($reservation->attachments as $attachment)
            <x-file-chip :name="$attachment->original_filename" :size="$attachment->file_size" :label="$attachment->requirementSnapshot?->name ?? 'Legacy attachment: original requirement not recorded'"
                :href="route($attachmentRoute, [$reservation, $attachment])" link-text="Download"/>
        @endforeach
    </div>
    <p class="app-note mt-2">Optional requirements may have no file.</p>
@endif
@if($reservation->replacedAttachments->isNotEmpty())
    <details class="rq-fold" data-replaced-files>
        <summary><x-app-icon name="history"/><span>Replaced files ({{ $reservation->replacedAttachments->count() }})</span></summary>
        <div class="rv-files">
            @foreach($reservation->replacedAttachments as $attachment)
                <x-file-chip :name="$attachment->original_filename" :size="$attachment->file_size" :label="($attachment->requirementSnapshot?->name ?? 'Earlier file').' · replaced '.$attachment->replaced_at->timezone('Asia/Manila')->format('M j, Y')"
                    :href="route($attachmentRoute, [$reservation, $attachment])" link-text="Download"/>
            @endforeach
        </div>
    </details>
@endif

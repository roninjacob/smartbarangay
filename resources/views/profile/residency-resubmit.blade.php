{{-- The resident's next step after corrections were requested or the residency was rejected ($resubmit). --}}
<x-ui.card icon="refresh" :title="$resubmit->title()" heading-id="resubmit-heading" id="resubmit" :subtitle="$resubmit->text()" class="pf-resubmit mb-4" data-residency-resubmit>
    <p class="app-note" data-resubmit-changes>{{ $resubmit->changedText() }}</p>
    @error('note')<div class="alert alert-danger" role="alert">{{ $message }}</div>@enderror
    @if($resubmit->wait())
        <p class="mb-0"><strong>{{ $resubmit->wait() }}</strong></p>
    @else
        <form method="POST" action="{{ route('resident.residency.review.store') }}">
            @csrf
            <label class="form-label" for="resubmit-note">{{ $resubmit->noteLabel() }}@unless($resubmit->isRejected())<span class="pf-optional"> (optional)</span>@endunless</label>
            <textarea id="resubmit-note" name="note" class="form-control" rows="2" maxlength="{{ \App\Models\ResidencyResubmission::NOTE_LENGTH }}" @required($resubmit->isRejected())>{{ is_string(old('note')) ? old('note') : '' }}</textarea>
            <div class="pf-actions"><button type="submit" class="btn btn-primary" data-saving-label="Sending…"><x-app-icon name="check"/>{{ $resubmit->action() }}</button></div>
        </form>
    @endif
</x-ui.card>

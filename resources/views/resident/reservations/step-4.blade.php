<h2 id="reservation-step-heading">Review and submit</h2>
<p class="rv-step-lead">Check each part, attach your files, then submit. Your request starts as <strong>Pending</strong>; submitting does not mean it is approved.</p>

<div class="rr-review">
    <section class="rr-review-block" aria-labelledby="review-service">
        <div class="rr-review-head"><h3 id="review-service"><x-app-icon name="document"/>Service</h3><a class="rr-edit" href="{{ route('resident.reservations.create') }}"><x-app-icon name="edit"/>Edit<span class="visually-hidden"> service</span></a></div>
        <dl class="rr-kv">
            <dt>Service</dt><dd>{{ $service->name }}</dd>
            <dt>Service Fee</dt><dd>{{ $wizard->fee($draft['reviewed_fee'] ?? null) }}</dd>
            <dt>Resident</dt><dd>{{ $residentInformation['resident_name'] }}</dd>
        </dl>
    </section>
    <section class="rr-review-block" aria-labelledby="review-appointment">
        <div class="rr-review-head"><h3 id="review-appointment"><x-app-icon name="calendar"/>Appointment</h3><a class="rr-edit" href="{{ route('resident.reservations.schedule') }}"><x-app-icon name="edit"/>Edit<span class="visually-hidden"> appointment</span></a></div>
        <div class="rr-appt">
            <span class="rr-date-chip is-lg" aria-hidden="true"><small>{{ $schedule->date->format('M') }}</small>{{ $schedule->date->format('j') }}</span>
            <div class="min-w-0"><b><time datetime="{{ $schedule->date->toDateString() }}">{{ $schedule->date->format('l, F j, Y') }}</time></b><span>{{ \App\View\Presenters\ResidentRequestCopy::session($schedule) }}</span></div>
        </div>
    </section>
    <section class="rr-review-block" aria-labelledby="review-information">
        <div class="rr-review-head"><h3 id="review-information"><x-app-icon name="account"/>Your information and answers</h3><a class="rr-edit" href="{{ route('resident.reservations.requirements') }}"><x-app-icon name="edit"/>Edit<span class="visually-hidden"> information and answers</span></a></div>
        @if($documentTemplate)
            @include('resident.reservations.document-review')
        @else
            <p class="app-note mb-0">This service has no document questions. Your name comes from your profile.</p>
        @endif
    </section>
</div>

<form method="POST" action="{{ route('resident.reservations.store') }}" enctype="multipart/form-data" class="rr-submit-form">
    @csrf
    <input type="hidden" name="confirmation_token" value="{{ $draft['confirmation_token'] }}">
    <section class="rr-review-block" aria-labelledby="review-files">
        <div class="rr-review-head"><h3 id="review-files"><x-app-icon name="upload"/>Files</h3><a class="rr-edit" href="{{ route('resident.reservations.requirements') }}"><x-app-icon name="edit"/>Edit<span class="visually-hidden"> requirements</span></a></div>
        @if($service->serviceRequirements->isEmpty())
            <p class="app-note mb-0">No requirements have been listed for this service. Contact the barangay office if you need guidance on what to prepare.</p>
        @else
            <fieldset class="m-0 p-0 border-0"><legend class="visually-hidden">Attach requirement files</legend>
                <div class="rv-upload-rules" id="upload-help"><span class="rv-badge is-muted">PDF, JPG/JPEG or PNG only</span><span class="rv-badge is-muted">Maximum 5 MB per file</span><span class="rv-badge is-muted">Private to you and authorized Admin reviewers</span></div>
                @if($note = $wizard->filesAgainNote())<p class="rc-info is-card" data-files-again><span class="app-avatar" aria-hidden="true"><x-app-icon name="upload"/></span><span>{{ $note }}</span></p>@endif
                <p class="app-note">If submission fails, select the files again.</p>
                @error('attachments')<p class="text-danger" role="alert">{{ $message }}</p>@enderror
                <div class="rr-uploads">
                    @foreach($service->serviceRequirements as $requirement)
                        <div @class(['rr-upload', 'is-invalid' => $errors->has('attachments.'.$requirement->id)]) data-upload-tile>
                            <div class="rr-upload-label">
                                <label class="form-label" for="requirement-file-{{ $requirement->id }}">{{ $requirement->name }}</label>
                                <span @class(['rv-tag', 'is-required' => $requirement->is_required])>{{ $requirement->is_required ? 'Required' : 'Optional' }}</span>
                            </div>
                            @if($requirement->description)<p class="rr-upload-hint">{{ $requirement->description }}</p>@endif
                            <div class="rr-drop" data-upload-drop>
                                <input id="requirement-file-{{ $requirement->id }}" name="attachments[{{ $requirement->id }}]" type="file" class="rr-drop-input @error('attachments.'.$requirement->id) is-invalid @enderror" accept=".pdf,.jpg,.jpeg,.png" @required($requirement->is_required) aria-describedby="upload-help file-error-{{ $requirement->id }}" data-upload-input>
                                <span class="rr-drop-empty" data-upload-empty>
                                    <span class="rr-drop-icon" aria-hidden="true"><x-app-icon name="upload"/></span>
                                    <span><b class="rr-drop-tap">Tap to choose a file</b><b class="rr-drop-drag">Drag a file here or browse</b><small>PDF, JPG or PNG · up to 5 MB</small></span>
                                </span>
                                <span class="rr-drop-file" data-upload-file hidden>
                                    <span class="rr-drop-icon is-done" aria-hidden="true"><x-app-icon name="check"/></span>
                                    <span class="min-w-0"><b data-upload-name></b><small data-upload-size></small></span>
                                </span>
                            </div>
                            <div class="rr-upload-actions" data-upload-actions hidden>
                                <label class="btn btn-ghost btn-sm" for="requirement-file-{{ $requirement->id }}"><x-app-icon name="refresh"/>Replace</label>
                                <button type="button" class="btn btn-ghost btn-sm sv-danger-link" data-upload-remove><x-app-icon name="trash"/>Remove</button>
                            </div>
                            @error('attachments.'.$requirement->id)<p id="file-error-{{ $requirement->id }}" class="invalid-feedback d-block" role="alert">{{ $message }}</p>@else<span id="file-error-{{ $requirement->id }}"></span>@enderror
                        </div>
                    @endforeach
                </div>
            </fieldset>
        @endif
    </section>

    <section class="rr-next-steps" aria-labelledby="next-steps-heading" data-what-happens-next>
        <h3 id="next-steps-heading">What happens next</h3>
        <ol class="rr-next-list">
            <li><span class="rr-next-num" aria-hidden="true">1</span><div><b>Review</b><p>The barangay office reviews your request.</p></div></li>
            <li><span class="rr-next-num" aria-hidden="true">2</span><div><b>Ready for pickup</b><p>You get a QR ticket after it is approved. We tell you when it is Ready for Pickup.</p></div></li>
            <li><span class="rr-next-num" aria-hidden="true">3</span><div><b>Pay and pick up</b><p>When it is Ready for Pickup, go to the barangay hall with your QR ticket to pay any fee and get your certificate.</p></div></li>
        </ol>
        <ul class="rr-good-to-know">
            <li>You can cancel it yourself while it is Pending. After that, you can ask the office to cancel it.</li>
            <li>You can have one active request per service.</li>
            <li>If you do not come, the request may be cancelled as a missed appointment.</li>
        </ul>
    </section>
    <x-ui.action-bar><a href="{{ route('resident.reservations.schedule') }}" class="btn btn-secondary"><x-app-icon name="chevron-left"/>Back</a><button class="btn btn-primary btn-lg" type="submit" data-saving-label="Submitting…"><x-app-icon name="check"/>Submit request</button></x-ui.action-bar>
</form>

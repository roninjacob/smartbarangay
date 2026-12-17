@extends('layouts.authenticated')
@section('dashboard')
@if ($errors->has('checkin'))
    <div class="alert alert-danger qr-checkin-error" role="alert">{{ $errors->first('checkin') }} The reservation was not changed.</div>
@endif
<x-ui.page-hero heading-id="qr-page-heading" eyebrow="Verification" icon="qr" title="Check a ticket before you release a document" art="scanner"
    text="Scan the resident's QR ticket. The system tells you if it is valid and who it belongs to."/>

<div class="qr-verification" data-qr-verification data-verify-url="{{ route('admin.qr-verification.verify') }}"
     data-iot-url="{{ url('/admin/iot-scanner') }}">
    <section class="dashboard-panel qr-scanner-panel" aria-labelledby="scanner-heading" data-reveal>
        <div class="dashboard-panel-heading">
            <span class="ui-card-icon" aria-hidden="true"><x-app-icon name="camera"/></span>
            <div><h2 id="scanner-heading">Scan a Resident ticket</h2><p class="panel-description">Position the complete ticket inside the camera view.</p></div>
            <div class="qr-modes" role="group" aria-label="Scanner mode">
                <button type="button" class="btn btn-primary" data-scanner-mode="laptop" aria-pressed="true"><x-app-icon name="camera"/>Laptop Camera</button>
                <button type="button" class="btn btn-outline-primary" data-scanner-mode="iot" aria-pressed="false"
                    @disabled(! config('iot.enabled') || config('session.driver') !== 'database')><x-app-icon name="chip"/>IoT Scanner</button>
            </div>
        </div>
        @if (! config('iot.enabled') || config('session.driver') !== 'database')
            <p class="qr-mode-note"><x-app-icon name="info"/>IoT Scanner is unavailable in this environment. Laptop Camera remains available.</p>
        @endif
        <div data-laptop-panel>
        <div class="qr-scanner-body">
            <div class="qr-camera-frame">
                <video data-qr-video muted playsinline aria-label="QR camera preview" hidden></video>
                <div class="qr-camera-placeholder" data-qr-placeholder><x-app-icon name="qr"/><p>Camera is off</p><small>Position the entire ticket QR code inside the camera preview.</small></div>
                <span class="qr-finder" aria-hidden="true"><i></i></span>
            </div>
            <p class="qr-scan-status" data-qr-status role="status" aria-live="polite">Ready to scan. Start the camera when the Resident presents their ticket.</p>
            <div class="qr-scanner-actions"><button type="button" class="btn btn-primary" data-qr-start><x-app-icon name="camera"/>Start Camera</button><button type="button" class="btn btn-outline-secondary" data-qr-stop disabled>Stop Camera</button><button type="button" class="btn btn-outline-primary" data-qr-next hidden>Scan Next Ticket</button></div>
            <p class="app-note mt-3 mb-0">Camera access requires permission and HTTPS or localhost. Only the ticket credential is sent for verification; camera images are not uploaded.</p>
            <noscript><p class="alert alert-warning mt-3">Enable JavaScript to use QR camera scanning.</p></noscript>
        </div>
        </div>
        <div class="qr-scanner-body" data-iot-panel hidden>
            <div class="iot-device-controls">
                <div><label class="form-label" for="iot-device">ESP32-CAM scanner</label>
                    <select class="form-select" id="iot-device" data-iot-device><option value="">Select a scanner</option></select></div>
                <button type="button" class="btn btn-outline-secondary" data-iot-refresh>Refresh</button>
                <button type="button" class="btn btn-outline-primary" data-iot-retry hidden>Resume scanner</button>
                <button type="button" class="btn btn-outline-secondary" data-iot-disconnect disabled>Pause</button>
            </div>
            <p class="qr-scan-status" data-iot-status role="status" aria-live="polite">Select a scanner to connect and open its camera.</p>
            <h3 class="visually-hidden">Camera Preview</h3>
            <div class="qr-camera-frame iot-camera-viewport" aria-label="Authenticated ESP32-CAM camera preview">
                <img alt="Recent image from the selected ESP32-CAM" data-iot-preview-image hidden>
                <div class="qr-camera-placeholder" data-iot-preview-placeholder><x-app-icon name="qr"/><p data-iot-preview-note>Waiting for a scanner</p></div>
                <div class="iot-scan-guide" data-iot-guide aria-hidden="true" hidden><span></span></div>
                <span class="iot-live-badge" data-iot-live hidden>Recent snapshot</span>
            </div>
            <p class="iot-preview-meta" data-iot-preview-meta aria-live="off"></p>
            <p class="app-note mb-0">Periodic snapshots, not live video. Hold the whole QR flat inside the guide, about 15–25 cm from the camera, with screen brightness up.</p>
            <dl class="iot-scanner-summary"><div><dt>Device activity</dt><dd data-iot-activity>Not connected</dd></div>
                <div><dt>Latest scan</dt><dd data-iot-latest>No scan received</dd></div></dl>
            <p class="app-note mb-0">The camera opens automatically for your session. Keep the complete ticket QR visible. Each result stays on screen, and on the scanner's lights and display, until you select Done or confirm check-in.</p>
        </div>
    </section>
    <div class="qr-side">
    <section class="dashboard-panel qr-result-panel" tabindex="-1" aria-labelledby="result-heading" aria-live="polite" aria-atomic="true" data-qr-result>
        <div class="dashboard-panel-heading"><span class="ui-card-icon" aria-hidden="true"><x-app-icon name="qr"/></span><div><h2 id="result-heading"><span class="qr-success-icon" data-qr-success-icon hidden><x-app-icon name="check"/></span><span data-qr-result-title>Verification result</span></h2><p class="panel-description" data-qr-result-message>No ticket scanned yet.</p></div></div>
        <div class="qr-result-body">
            <div class="qr-result-idle" aria-hidden="true"><span class="qr-idle-ticket"><i></i><b></b><b></b><b></b></span></div>
            <p class="qr-verification-note">Verification only. Scanning does not check in the Resident or change the reservation status.</p>
            <p class="qr-id-check" data-qr-id-check hidden><x-app-icon name="account"/><strong>Check a valid ID before releasing.</strong></p>
            <dl class="qr-result-details" data-qr-details hidden>
                <div><dt>Resident</dt><dd data-qr-resident></dd></div><div><dt>Service</dt><dd data-qr-service></dd></div><div><dt>Schedule</dt><dd data-qr-schedule></dd></div><div><dt>Reservation Status</dt><dd data-qr-reservation-status></dd></div>
            </dl>
        </div>
    </section>
    <section class="dashboard-panel qr-steps" aria-labelledby="steps-heading" data-reveal>
        <h2 id="steps-heading">At the counter</h2>
        <ol>
            <li><b>Scan the ticket.</b> The resident shows it on a phone or on paper.</li>
            <li><b>Check a valid ID.</b> The name and face must match the ticket.</li>
            <li><b>Confirm the check-in.</b> Then release the document.</li>
        </ol>
    </section>
    {{-- The beeps have no card of their own: iot-audio.js needs these controls to play them, so they stay hidden. --}}
    <div data-iot-audio data-audio-scope="{{ auth()->id() }}" hidden>
        <input type="checkbox" data-iot-audio-enabled><input type="range" min="0" max="100" step="5" data-iot-audio-volume>
        <button type="button" data-iot-audio-test></button><button type="button" data-iot-audio-activate></button><span data-iot-audio-status></span>
    </div>
    </div>
    {{-- One result window for every outcome. It stays open until the Admin acts; the scanner's LED and OLED follow it. --}}
    <div class="modal qr-result-modal" tabindex="-1" aria-labelledby="qr-result-modal-title" aria-describedby="qr-result-modal-lead" data-qr-result-modal>
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content" data-qr-modal-content>
                <div class="modal-header">
                    <span class="qr-outcome-icon is-success" data-qr-modal-icon-success aria-hidden="true"><x-app-icon name="check"/></span>
                    <span class="qr-outcome-icon is-denied" data-qr-modal-icon-denied aria-hidden="true" hidden>
                        <svg class="app-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false"><circle cx="12" cy="12" r="9"/><path d="m9 9 6 6m0-6-6 6"/></svg>
                    </span>
                    <div class="qr-outcome-heading">
                        <p class="qr-outcome-eyebrow" data-qr-modal-eyebrow>QR ticket verification</p>
                        <h2 class="modal-title h5" id="qr-result-modal-title" data-qr-modal-title></h2>
                    </div>
                </div>
                <div class="modal-body">
                    <p class="qr-outcome-lead" id="qr-result-modal-lead" data-qr-modal-lead></p>
                    <p class="alert alert-danger" role="alert" data-qr-modal-residency-warning hidden></p>
                    <div class="qr-identity" data-qr-modal-identity hidden>
                        <span class="qr-identity-photo">
                            <img alt="" width="96" height="96" data-qr-modal-photo hidden>
                            <span class="qr-identity-empty" data-qr-modal-no-photo><x-app-icon name="account"/><small>No photo</small></span>
                        </span>
                        <p class="qr-id-check"><x-app-icon name="account"/><span><strong>Check a valid ID before releasing.</strong> The name and face must match this ticket.</span></p>
                    </div>
                    <dl class="qr-outcome-details" data-qr-modal-details>
                        <div><dt>Resident</dt><dd><span data-qr-modal-resident></span><small class="qr-identity-now" data-qr-modal-resident-now hidden></small></dd></div>
                        <div><dt>Reference</dt><dd data-qr-modal-reference></dd></div>
                        <div><dt>Service</dt><dd data-qr-modal-service></dd></div>
                        <div><dt>Schedule</dt><dd data-qr-modal-schedule></dd></div>
                        <div><dt>Reservation status</dt><dd data-qr-modal-status></dd></div>
                        <div><dt>Verified</dt><dd data-qr-modal-verified></dd></div>
                    </dl>
                    <p class="qr-outcome-note" data-qr-modal-note role="status" aria-live="polite"></p>
                </div>
                <div class="modal-footer qr-outcome-actions">
                    <button type="button" class="btn btn-outline-secondary" data-qr-modal-done>Done</button>
                    <a class="btn btn-outline-primary" data-qr-modal-open hidden>Open reservation</a>
                    <form method="POST" data-qr-modal-checkin hidden>
                        @csrf
                        <input type="hidden" name="confirm_checkin" value="1">
                        <input type="hidden" name="iot_event" data-qr-modal-event disabled>
                        <button class="btn btn-primary" type="submit" data-qr-modal-confirm>Confirm Check-in</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

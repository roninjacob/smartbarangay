{{-- Desktop only: what was chosen so far, as the stub of the ticket the resident will get. In step 1 it follows the
     chosen card (resident-requests.js); phones show the choice above the Continue button instead. --}}
<aside class="rr-stub" aria-labelledby="stub-heading" data-reveal>
    <header class="rr-stub-head"><x-brand-mark/><div><h2 id="stub-heading">Your request so far</h2><p>It fills in as you go.</p></div></header>
    <ol class="rr-stub-rows">
        <li @class(['is-done' => isset($service)]) data-pick-row><span class="rr-stub-icon" aria-hidden="true"><x-app-icon name="document"/></span><div><small>Document</small><b data-pick-name>{{ $service->name ?? 'Not chosen yet' }}</b></div></li>
        <li @class(['is-done' => isset($service)]) data-pick-row><span class="rr-stub-icon" aria-hidden="true"><x-app-icon name="cash"/></span><div><small>Fee</small><b data-pick-fee>{{ isset($service) ? $wizard->fee($service->fee_amount) : '—' }}</b></div></li>
        <li><span class="rr-stub-icon" aria-hidden="true"><x-app-icon name="calendar"/></span><div><small>Appointment</small><b>You pick it in step 3</b></div></li>
        <li><span class="rr-stub-icon" aria-hidden="true"><x-app-icon name="qr"/></span><div><small>QR ticket</small><b>You get it after approval</b></div></li>
    </ol>
    <p class="rr-stub-note"><x-app-icon name="info"/><span>Nothing is sent until you press <b>Submit request</b> in the last step.</span></p>
</aside>

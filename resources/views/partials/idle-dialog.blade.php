{{-- Idle sign-out warning (08C). idle-timeout.js opens it shortly before the server ends the session; the server
     decides (SignOutWhenIdle) and works without this dialog. Data: view composer in AppServiceProvider. --}}
<dialog class="ui-confirm" id="idle-dialog" aria-labelledby="idle-title" aria-describedby="idle-text"
        data-idle-dialog data-idle-url="{{ route('session.activity') }}" data-idle-login="{{ route('login') }}"
        data-idle-seconds="{{ $idleSecondsLeft }}" data-idle-warning="{{ $idleWarningSeconds }}">
    <div class="ui-confirm-body">
        <span class="ui-confirm-icon" aria-hidden="true"><x-app-icon name="clock"/></span>
        <div class="min-w-0">
            <h2 class="ui-confirm-title" id="idle-title">Are you still there?</h2>
            <p class="ui-confirm-detail" id="idle-text">You'll be signed out in <strong data-idle-left>2 minutes</strong> to protect your account. Anything not saved on this page will be lost.</p>
            <p class="ui-confirm-detail mt-2" role="alert" data-idle-error hidden></p>
        </div>
        <div class="ui-confirm-actions">
            <button type="submit" form="idle-sign-out" class="btn btn-secondary">Sign out</button>
            <button type="button" class="btn btn-primary" data-idle-stay>Stay signed in</button>
        </div>
    </div>
    <form id="idle-sign-out" method="POST" action="{{ route('logout') }}" data-unsaved-skip hidden>@csrf</form>
</dialog>

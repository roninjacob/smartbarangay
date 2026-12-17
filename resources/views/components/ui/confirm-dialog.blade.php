{{-- One accessible confirmation dialog for destructive or final actions. A form opts in with
     data-confirm="Question" (plus optional data-confirm-detail, data-confirm-action and data-confirm-tone="danger").
     confirm-dialog.js opens this dialog before the form is sent; the same form and server rules are used, and
     without JavaScript the form submits as before. The native <dialog> traps focus and closes on Esc. --}}
<dialog class="ui-confirm" id="ui-confirm" aria-labelledby="ui-confirm-title" aria-describedby="ui-confirm-detail" data-confirm-dialog>
    <form method="dialog" class="ui-confirm-body">
        <span class="ui-confirm-icon" aria-hidden="true"><x-app-icon name="alert"/></span>
        <div class="min-w-0">
            <h2 class="ui-confirm-title" id="ui-confirm-title" data-confirm-title>Are you sure?</h2>
            <p class="ui-confirm-detail" id="ui-confirm-detail" data-confirm-text>Please confirm this action.</p>
        </div>
        <div class="ui-confirm-extra" data-confirm-extra></div>
        <div class="ui-confirm-actions">
            <button type="submit" class="btn btn-secondary" value="cancel" data-confirm-cancel>Go back</button>
            <button type="submit" class="btn btn-danger" value="confirm" data-confirm-accept>Confirm</button>
        </div>
    </form>
</dialog>

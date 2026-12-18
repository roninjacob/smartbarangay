{{--
    Iisang accessible na confirmation dialog para sa delete o final na actions. Mag-opt in ang form gamit ang
    data-confirm="Question" (at optional na data-confirm-detail, data-confirm-action at
    data-confirm-tone="danger"). Binubuksan ito ng confirm-dialog.js bago i-send ang form; parehong form at
    server rules, at kapag walang JavaScript, normal na nagsu-submit. Ang native <dialog> ang nagta-trap ng
    focus at nagsasara sa Esc.
--}}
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

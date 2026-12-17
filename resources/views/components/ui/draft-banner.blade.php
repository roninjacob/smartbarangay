@props(['user'])
{{-- Offers work that was not saved before the page was closed or refreshed (unsaved-guard.js). The draft lives only in
     this browser, for this account, for 24 hours. --}}
<template data-draft-banner data-draft-user="{{ $user }}">
    <section class="ui-draft">
        <span class="ui-draft-icon" aria-hidden="true"><x-app-icon name="history"/></span>
        <p class="ui-draft-text"><strong>You have unsaved changes from earlier.</strong><small data-draft-section></small></p>
        <div class="ui-draft-actions">
            <button type="button" class="btn btn-sm btn-primary" data-draft-restore>Restore</button>
            <button type="button" class="btn btn-sm btn-secondary" data-draft-discard>Discard</button>
        </div>
    </section>
</template>

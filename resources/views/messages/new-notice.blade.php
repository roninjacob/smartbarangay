{{-- Itinuturo ang conversation sa ibaba ng page kapag may bagong sinulat ang kabilang side. --}}
@if($conversation->newCount() > 0)
    <x-ui.notice class="is-compact mb-3" severity="action" icon="mail" :title="$conversation->newCount() === 1 ? 'You have a new message' : 'You have '.$conversation->newCount().' new messages'"
        reason="The conversation is on this page." href="#messages" action="Read and reply" :heading-level="2" data-new-message-notice/>
@endif

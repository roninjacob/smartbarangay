@props(['steps', 'total', 'labels' => true])
{{-- Where a request is in the normal flow: five stops, the current one in gold. Used on Home, My Requests and the request page. --}}
<span {{ $attributes->class(['rr-path']) }} role="img" aria-label="Step {{ $steps }} of {{ $total }}" style="--done: {{ $steps - 1 }}; --gaps: {{ $total - 1 }}">
    <span class="rr-path-line"><i></i></span>
    @foreach([['document', 'Submitted'], ['search', 'Review'], ['check', 'Approved'], ['bag', 'Pickup'], ['check-circle', 'Done']] as [$icon, $label])
        <span @class(['rr-path-stop', 'is-done' => $loop->iteration < $steps || $steps === $total, 'is-current' => $loop->iteration === $steps && $steps < $total]) style="--card-i: {{ $loop->index }}">
            <span class="rr-path-dot"><x-app-icon :name="$icon"/></span>@if($labels)<small>{{ $label }}</small>@endif
        </span>
    @endforeach
</span>

@props(['steps', 'total', 'labels' => true])
{{--
    Nasaan ang request sa normal na flow: limang hinto, gold ang kasalukuyan. Gamit sa Home, My Requests at
    request page.
--}}
<span {{ $attributes->class(['rr-path']) }} role="img" aria-label="Step {{ $steps }} of {{ $total }}" style="--done: {{ $steps - 1 }}; --gaps: {{ $total - 1 }}">
    <span class="rr-path-line"><i></i></span>
    @foreach([['document', 'Submitted'], ['search', 'Review'], ['check', 'Approved'], ['bag', 'Pickup'], ['check-circle', 'Done']] as [$icon, $label])
        <span @class(['rr-path-stop', 'is-done' => $loop->iteration < $steps || $steps === $total, 'is-current' => $loop->iteration === $steps && $steps < $total]) style="--card-i: {{ $loop->index }}">
            <span class="rr-path-dot"><x-app-icon :name="$icon"/></span>@if($labels)<small>{{ $label }}</small>@endif
        </span>
    @endforeach
</span>

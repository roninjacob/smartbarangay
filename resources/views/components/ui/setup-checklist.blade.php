@props(['setup'])
{{-- Setup checklist sa tabi ng bawat step: ano ang tapos at ano pa ang kailangan, may link para ayusin. --}}
<aside {{ $attributes->class(['ui-card', 'sv-checklist']) }} aria-labelledby="setup-checklist-heading" data-setup-checklist>
    @php($checks = $setup->checklist())
    @php($done = count(array_filter($checks, fn ($item) => $item['done'])))
    <div class="sv-check-head">
        <h2 class="ui-card-title" id="setup-checklist-heading">Setup checklist</h2>
        <span class="sv-meter" style="--portion: {{ 100 * $done / count($checks) }}%" aria-hidden="true">{{ $done }}/{{ count($checks) }}</span>
    </div>
    <p class="ui-card-sub">{{ $setup->hint() }}</p>
    <ul class="sv-checklist-list">
        @foreach($checks as $item)
            <li @class(['sv-check', 'is-done' => $item['done'], 'is-current' => $setup->current === $loop->iteration])>
                <span class="sv-check-icon" aria-hidden="true"><x-app-icon :name="$item['done'] ? 'check' : 'minus'"/></span>
                <span class="min-w-0">
                    <span class="sv-check-label">{{ $item['label'] }}<span class="visually-hidden">: {{ $item['done'] ? 'done' : 'not yet' }}</span></span>
                    <span class="sv-check-detail">{{ $item['detail'] }}</span>
                </span>
            </li>
        @endforeach
    </ul>
    @if($setup->checklistOfficialsWarning())
        <p class="sv-callout is-warn sv-checklist-note" data-officials-warning>{{ $setup->checklistOfficialsWarning() }} <a href="{{ $setup->officialsUrl() }}">Open Barangay officials</a></p>
    @endif
    {{ $slot }}
</aside>

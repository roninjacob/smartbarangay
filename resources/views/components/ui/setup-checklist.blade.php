@props(['setup'])
{{-- Setup checklist sa tabi ng bawat step: ano ang tapos at ano pa ang kailangan, may link para ayusin. --}}
<aside {{ $attributes->class(['ui-card', 'sv-checklist']) }} aria-labelledby="setup-checklist-heading" data-setup-checklist>
    <h2 class="ui-card-title" id="setup-checklist-heading">Setup checklist</h2>
    <p class="ui-card-sub">{{ $setup->hint() }}</p>
    <ul class="sv-checklist-list">
        @foreach($setup->checklist() as $item)
            <li @class(['sv-check', 'is-done' => $item['done']])>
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

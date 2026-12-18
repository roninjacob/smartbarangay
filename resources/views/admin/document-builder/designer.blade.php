{{-- Service setup step 3: layout designer ng certificate (document-designer.js). --}}
@extends('admin.services.setup')
@section('setup-wide')
@if(!$available)
    <x-ui.card icon="document" title="Design Document Layout">
        <div class="alert alert-warning mb-3" role="alert">The official PDF has changed or is unavailable. This configuration keeps its original reference. Review the document configuration before designing its layout.</div>
        <a class="btn btn-secondary" href="{{ route('admin.services.document-configuration.index', $service) }}"><x-app-icon name="chevron-left"/>Back to the document</a>
    </x-ui.card>
@else
<section class="dz" aria-labelledby="designer-heading" data-document-designer>
    <script type="application/json" data-designer-data>{!! json_encode($designer, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
    <header class="dz-bar">
        <div class="dz-bar-title min-w-0">
            <a class="btn btn-ghost btn-sm" href="{{ route('admin.services.document-configuration.index', $service) }}"><x-app-icon name="chevron-left"/>Document</a>
            <h2 id="designer-heading">Design Document Layout</h2>
        </div>
        <div class="dz-bar-group" role="group" aria-label="Document pages">
            <button type="button" class="btn btn-secondary btn-sm" data-designer-previous disabled aria-label="Previous Page"><x-app-icon name="chevron-left"/></button>
            <span class="dz-page" data-designer-page>Loading…</span>
            <button type="button" class="btn btn-secondary btn-sm" data-designer-next disabled aria-label="Next Page"><x-app-icon name="chevron"/></button>
        </div>
        <div class="dz-bar-group" role="group" aria-label="Zoom">
            <button type="button" class="btn btn-secondary btn-sm" data-designer-zoom="out" aria-label="Zoom out"><x-app-icon name="minus"/></button>
            <button type="button" class="btn btn-secondary btn-sm" data-designer-zoom="fit" aria-pressed="true">Fit</button>
            <button type="button" class="btn btn-secondary btn-sm" data-designer-zoom="actual" aria-pressed="false">100%</button>
            <button type="button" class="btn btn-secondary btn-sm" data-designer-zoom="in" aria-label="Zoom in"><x-app-icon name="plus"/></button>
            <span class="dz-zoom" data-designer-zoom-label aria-live="polite">Fit</span>
        </div>
        <div class="dz-bar-group dz-bar-end">
            <div class="form-check form-switch dz-switch">
                <input class="form-check-input" type="checkbox" role="switch" id="designer-sample" data-designer-sample checked>
                <label class="form-check-label" for="designer-sample">Preview with Sample Data</label>
            </div>
            <button type="button" class="btn btn-primary" data-designer-save disabled><x-app-icon name="check"/>Save Layout</button>
        </div>
    </header>
    <p class="dz-status" role="status" aria-live="polite" data-designer-status>Loading the official PDF…</p>

    <div class="dz-grid">
        <div class="dz-stage" data-designer-stage>
            <div class="dz-sheet" data-designer-sheet hidden>
                <canvas data-designer-canvas role="img" aria-label="Official document page"></canvas>
                <canvas class="dz-text" data-designer-text aria-hidden="true"></canvas>
                <div class="dz-guides" data-designer-guides aria-hidden="true">
                    <span class="dz-guide is-margin" data-guide="margin"></span>
                    <span class="dz-guide is-v" data-guide="center-x"></span>
                    <span class="dz-guide is-h" data-guide="center-y"></span>
                </div>
                <div class="dz-overlay" data-designer-overlay role="group" aria-label="Document field placements" tabindex="0"></div>
            </div>
        </div>

        <aside class="dz-tools" aria-label="Designer tools">
            <fieldset class="dz-panel" data-designer-settings disabled>
                <legend class="dz-panel-title" data-designer-selected>Select a placed field</legend>
                <p class="dz-panel-note" data-designer-hint>Click a box on the page to change it.</p>
                <div class="dz-pair">
                    <label class="dz-num"><span>From left</span><span class="dz-num-box"><input type="number" class="form-control" step="0.5" min="0" data-designer-input="x_position"><small>mm</small></span></label>
                    <label class="dz-num"><span>From top</span><span class="dz-num-box"><input type="number" class="form-control" step="0.5" min="0" data-designer-input="y_position"><small>mm</small></span></label>
                    <label class="dz-num"><span>Width</span><span class="dz-num-box"><input type="number" class="form-control" step="0.5" min="1" data-designer-input="width"><small>mm</small></span></label>
                    <label class="dz-num"><span>Height</span><span class="dz-num-box"><input type="number" class="form-control" step="0.5" min="1" data-designer-input="height"><small>mm</small></span></label>
                </div>
                <div class="dz-row">
                    <label class="dz-label" for="designer-font">Text size</label>
                    <div class="ui-stepper">
                        <button type="button" class="ui-stepper-btn" data-designer-font-step="-0.5" aria-label="Smaller text"><x-app-icon name="minus"/></button>
                        <input id="designer-font" type="number" class="form-control ui-stepper-input" min="{{ $designer['typography']['min_size'] }}" max="{{ $designer['typography']['max_size'] }}" step="0.5" value="12" data-designer-font>
                        <button type="button" class="ui-stepper-btn" data-designer-font-step="0.5" aria-label="Larger text"><x-app-icon name="plus"/></button>
                    </div>
                    <small class="dz-unit">pt</small>
                </div>
                <div class="dz-row" role="radiogroup" aria-label="Alignment">
                    <span class="dz-label">Alignment</span>
                    <div class="dz-seg">
                        @foreach(['left' => 'Left', 'center' => 'Centre', 'right' => 'Right'] as $value => $label)
                            <button type="button" class="dz-seg-btn" role="radio" aria-checked="false" data-designer-align="{{ $value }}" title="{{ $label }}"><x-app-icon :name="'align-'.$value"/><span class="visually-hidden">{{ $label }}</span></button>
                        @endforeach
                    </div>
                </div>
                <div class="dz-row dz-row-block" role="radiogroup" aria-label="Long text">
                    <span class="dz-label">Long text</span>
                    <div class="dz-seg is-wide">
                        <button type="button" class="dz-seg-btn" role="radio" aria-checked="false" data-designer-behavior="auto_resize">Shrink to fit</button>
                        <button type="button" class="dz-seg-btn" role="radio" aria-checked="false" data-designer-behavior="wrap">Wrap lines</button>
                    </div>
                </div>
                <p class="dz-panel-note">Line spacing {{ $designer['typography']['line_height'] }} · {{ $designer['typography']['label'] }}, the same font file as the PDF.</p>
                <button type="button" class="btn btn-ghost sv-danger-link w-100" data-designer-remove><x-app-icon name="trash"/>Remove from Layout</button>
            </fieldset>

            <section class="dz-panel" aria-labelledby="designer-add-heading">
                <h3 class="dz-panel-title" id="designer-add-heading">Add to the page</h3>
                <p class="dz-panel-note">Choose a detail, then click where it goes. You can also drag it onto the page.</p>
                @foreach($designerPanels->groups() as $group)
                    <h4 class="dz-group-title">{{ $group['title'] }} <small>{{ $group['note'] }}</small></h4>
                    <div class="dz-tool-list">
                        @forelse($group['fields'] as $field)
                            <button type="button" class="dz-tool" data-designer-field="{{ $field['key'] }}" draggable="true"><x-app-icon name="plus"/>{{ $field['label'] }}</button>
                        @empty
                            <p class="dz-panel-note">None yet.</p>
                        @endforelse
                    </div>
                @endforeach
                <a class="btn btn-ghost btn-sm" href="{{ route('admin.services.document-fields.create', $service) }}"><x-app-icon name="plus"/>Add Custom Field</a>
            </section>

            <section class="dz-panel" aria-labelledby="designer-placed-heading">
                <h3 class="dz-panel-title" id="designer-placed-heading">On this page</h3>
                <div class="dz-tool-list" data-designer-placed></div>
                <div class="form-check form-switch dz-switch mt-2">
                    <input class="form-check-input" type="checkbox" role="switch" id="designer-snap" data-designer-snap checked>
                    <label class="form-check-label" for="designer-snap">Snap to the centre and margins</label>
                </div>
                <p class="dz-panel-note">Sample data is made up for the preview. It never uses resident records.</p>
            </section>
        </aside>
    </div>
    <noscript><p class="alert alert-warning">Enable JavaScript to use the visual document designer.</p></noscript>
</section>
@endif
@endsection

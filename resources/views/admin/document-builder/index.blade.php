{{-- Service setup step 3: listahan ng fields ng certificate. --}}
@extends('admin.services.setup')
@section('setup')
@if($errors->any())<div class="alert alert-danger" role="alert"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

<x-ui.card icon="document" title="Certificate PDF" subtitle="The blank official document. The master PDF is separate from the files a resident submits." heading-id="certificate-pdf-heading">
    @if($service->documentTemplate)
        <div class="sv-file">
            <span class="sv-file-icon" aria-hidden="true"><x-app-icon name="document"/></span>
            <dl class="sv-file-facts">
                <div class="sv-file-name"><dt>Current file</dt><dd class="text-break">{{ $service->documentTemplate->original_filename }}</dd></div>
                <div><dt>Format / Size</dt><dd>{{ $service->documentTemplate->format() }} · {{ number_format($service->documentTemplate->file_size / 1024, 1) }} KB</dd></div>
                <div><dt>Uploaded</dt><dd>{{ $service->documentTemplate->uploaded_at->timezone('Asia/Manila')->format('F j, Y, g:i A') }}</dd></div>
            </dl>
        </div>
        <div class="sv-file-actions">
            @if($service->documentTemplate->format() === 'PDF')
                <a href="{{ route('admin.services.template.download', $service) }}" class="btn btn-secondary btn-sm"><x-app-icon name="download"/>Download Blank PDF</a>
            @else
                <p class="sv-inline-warning"><x-app-icon name="alert"/>Replace this legacy file with a PDF to preview or print blank templates.</p>
            @endif
            <form method="POST" action="{{ route('admin.services.template.destroy', $service) }}"
                data-confirm="Remove the certificate PDF?" data-confirm-detail="Removal applies to the current master PDF only. Requests already made keep their own copy, and the service stays." data-confirm-action="Remove Template">
                @csrf @method('DELETE')
                <input type="hidden" name="template_id" value="{{ $service->documentTemplate->id }}">
                <input type="hidden" name="template_revision" value="{{ $service->documentTemplate->revision() }}">
                <input type="hidden" name="next" value="document">
                <input type="hidden" name="confirm_removal" value="" data-confirm-value="1">
                <noscript><div class="form-check my-2"><input id="confirm-template-removal" type="checkbox" name="confirm_removal" value="1" class="form-check-input" required><label class="form-check-label" for="confirm-template-removal">I confirm removal of the current master template.</label></div></noscript>
                <button type="submit" class="btn btn-ghost btn-sm sv-danger-link" data-saving-label="Removing…"><x-app-icon name="trash"/>Remove Template</button>
            </form>
        </div>
    @else
        <x-ui.empty-state icon="upload" title="No template uploaded"><p>Upload the blank certificate as a PDF. You can still accept requests without one and prepare the document by hand.</p></x-ui.empty-state>
    @endif

    @if($service->fee_amount === null)
        <p class="sv-inline-warning"><x-app-icon name="alert"/>Save a fee in step 1 before uploading a file. <a href="{{ route('admin.services.edit', $service) }}">Go to Details &amp; fee</a></p>
    @else
        <form method="POST" action="{{ route('admin.services.update', $service) }}" enctype="multipart/form-data" class="sv-upload">
            @csrf @method('PUT')
            <input type="hidden" name="edit_revision" value="{{ $editRevision }}">
            <input type="hidden" name="name" value="{{ $service->name }}">
            <input type="hidden" name="description" value="{{ $service->description }}">
            <input type="hidden" name="fee_amount" value="{{ $service->fee_amount }}">
            <label class="sv-drop" for="official-template">
                <x-app-icon name="upload"/>
                <span><strong>{{ $service->documentTemplate ? 'Replace Template' : 'Choose a PDF to upload' }}</strong><small>PDF only · up to 10 MB</small></span>
            </label>
            <input id="official-template" type="file" name="official_template" accept=".pdf,application/pdf" required @class(['form-control', 'is-invalid' => $errors->has('official_template')]) aria-describedby="template-help{{ $errors->has('official_template') ? ' template-error' : '' }}">
            <p id="template-help" class="form-text">Replacing the file keeps old requests as they were. You will place the details again on the new file.</p>
            @error('official_template')<p id="template-error" class="invalid-feedback d-block">{{ $message }}</p>@enderror
            <div class="sv-form-foot"><button class="btn btn-primary" type="submit" name="next" value="document" data-saving-label="Uploading…"><x-app-icon name="upload"/>{{ $service->documentTemplate ? 'Upload new file' : 'Upload PDF' }}</button></div>
        </form>
    @endif
</x-ui.card>

<x-ui.card icon="edit" title="Automatic filling" subtitle="Fill the resident’s details into the certificate when you print it." heading-id="builder-heading">
    @if($template)<p @class(['sv-callout', 'is-ok' => $readiness === 'Ready for new document requests.']) role="status">{{ $readiness }}</p>@endif
    @if($template && ! $template->matchesCurrentPdf())<p class="sv-callout is-warn" role="status">The official PDF has changed, was removed, or its original integrity evidence is unavailable. Needs reconfiguration. New document requests are blocked until this configuration is reviewed against the current master.</p>@endif
    @if($template && ! $template->matchesCurrentPdf() && $pdfAvailable)
        <form method="POST" action="{{ route('admin.services.document-configuration.update', $service) }}" class="sv-callout-form">
            @csrf @method('PATCH')
            <input type="hidden" name="version" value="{{ $template->version }}">
            <input type="hidden" name="is_active" value="0"><input type="hidden" name="reconfigure" value="1">
            <input type="hidden" name="pdf_id" value="{{ $service->documentTemplate->id }}">
            <input type="hidden" name="pdf_revision" value="{{ $service->documentTemplate->revision() }}">
            <p class="mb-2">Keep the details, clear their old places, and review the current file before switching it on. Past requests are unchanged.</p>
            <button type="submit" class="btn btn-primary btn-sm">Reconfigure for Current Master</button>
        </form>
    @endif
    @if(!$template && !$pdfAvailable)
        <x-ui.empty-state icon="document" title="Upload an official PDF first"><p>Upload the certificate PDF above, then come back here to fill it in automatically.</p></x-ui.empty-state>
    @else
        <form method="POST" action="{{ $template ? route('admin.services.document-configuration.update', $service) : route('admin.services.document-configuration.store', $service) }}" class="sv-inline-form">
            @csrf
            @if($template) @method('PATCH')<input type="hidden" name="version" value="{{ $template->version }}">
            @else<input type="hidden" name="pdf_id" value="{{ $service->documentTemplate->id }}"><input type="hidden" name="pdf_revision" value="{{ $service->documentTemplate->revision() }}">@endif
            <div class="ui-field mb-0">
                <label class="form-label" for="configuration-active">Fill in automatically</label>
                <select id="configuration-active" name="is_active" class="form-select"><option value="1" @selected(old('is_active', $template?->is_active ?? true))>On (Active)</option><option value="0" @selected(!old('is_active', $template?->is_active ?? true))>Off (Inactive)</option></select>
            </div>
            <button class="btn {{ $template ? 'btn-secondary' : 'btn-primary' }}" type="submit">{{ $template ? 'Save Configuration Status' : 'Create Configuration' }}</button>
        </form>
        @if($template)
            <dl class="sv-meta">
                <div><dt>Referenced PDF</dt><dd class="text-break">{{ $template->source_filename }}</dd></div>
                <div><dt>Configuration version</dt><dd>{{ $template->version }}</dd></div>
                <div><dt>Created by</dt><dd>{{ $template->creator?->name ?? 'Former account' }}</dd></div>
            </dl>
        @endif
    @endif
</x-ui.card>

@if($template)
<x-ui.card icon="list" title="Details on the certificate" :subtitle="$fields->count().' '.\Illuminate\Support\Str::plural('detail', $fields->count()).' · what prints and who provides it'" heading-id="builder-fields-heading" :padded="false" class="sv-list-card">
    <x-slot:actions>
        @if($pdfAvailable && $template->matchesCurrentPdf())<a class="btn btn-primary btn-sm" href="{{ route('admin.services.document-layout.edit', $service) }}"><x-app-icon name="move"/>Design Document Layout</a>@endif
        <a class="btn btn-secondary btn-sm" href="{{ route('admin.services.document-fields.create', $service) }}"><x-app-icon name="plus"/>Add Field</a>
    </x-slot:actions>
    @if($fields->isEmpty())
        <x-ui.empty-state icon="list" title="No document fields yet"><p>Open the designer to place the resident’s name and other details, or add a question residents answer.</p></x-ui.empty-state>
    @else
        <ul class="sv-rows list-unstyled" aria-labelledby="builder-fields-heading">
            @foreach($fields as $field)
                <li class="sv-row">
                    <span @class(['sv-row-icon', 'is-system' => $field->source === 'system']) aria-hidden="true"><x-app-icon :name="['text' => 'text', 'number' => 'hash', 'date' => 'calendar', 'dropdown' => 'list'][$field->field_type->value]"/></span>
                    <div class="sv-row-main">
                        <p class="sv-row-title">{{ $field->label }}</p>
                        <p class="sv-row-text">{{ $field->source === 'system' ? 'From the resident’s account' : 'Answered by the resident' }} · {{ $field->field_type->label() }} · {{ $field->is_required ? 'Required' : 'Optional' }}@if($field->options) · {{ count($field->options) }} {{ \Illuminate\Support\Str::plural('choice', count($field->options)) }}@endif</p>
                        <p class="sv-row-badges">
                            @forelse($field->positions as $position)
                                <x-ui.badge tone="ok" icon="check">On page {{ $position->page_number }}</x-ui.badge>
                            @empty
                                <x-ui.badge tone="warn">Not placed yet</x-ui.badge>
                            @endforelse
                        </p>
                    </div>
                    <div class="sv-row-actions">
                        <a class="btn btn-sm btn-secondary" href="{{ route('admin.services.document-fields.edit', [$service, $field]) }}" aria-label="Edit {{ $field->label }}"><x-app-icon name="edit"/>Edit</a>
                        <form method="POST" action="{{ route('admin.services.document-fields.destroy', [$service, $field]) }}"
                            data-confirm="Delete {{ $field->label }}?" data-confirm-detail="The detail and its place on the certificate are removed. The official PDF and past requests stay the same." data-confirm-action="Delete Field">
                            @csrf @method('DELETE')
                            <input type="hidden" name="version" value="{{ $template->version }}">
                            <button class="btn btn-sm btn-ghost sv-danger-link" type="submit" aria-label="Delete {{ $field->label }}"><x-app-icon name="trash"/>Delete</button>
                        </form>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</x-ui.card>
@endif

<x-ui.action-bar class="sv-actions">
    <a class="btn btn-secondary" href="{{ $setup->previousUrl() }}"><x-app-icon name="chevron-left"/>Back</a>
    <a class="btn btn-primary" href="{{ $setup->nextUrl() }}">{{ $setup->nextLabel() }}<x-app-icon name="arrow"/></a>
</x-ui.action-bar>
@endsection

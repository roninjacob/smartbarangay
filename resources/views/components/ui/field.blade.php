@props(['name', 'label', 'type' => 'text', 'id' => null, 'value' => null, 'help' => null, 'required' => false])
{{-- Labelled input with help text and the server-side validation message (app pages; the auth pages keep x-form-field). --}}
@php($fieldId = $id ?? $name)
@php($describedBy = trim(($help ? $fieldId.'-help ' : '').($errors->has($name) ? $fieldId.'-error' : '')))
<div class="ui-field">
    <label class="form-label" for="{{ $fieldId }}">{{ $label }}@if($required)<span class="ui-field-required" aria-hidden="true"> *</span>@endif</label>
    <input {{ $attributes->class(['form-control', 'is-invalid' => $errors->has($name)]) }} id="{{ $fieldId }}" name="{{ $name }}" type="{{ $type }}" value="{{ old($name, $value) }}" @required($required) @if($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif @if($errors->has($name)) aria-invalid="true" @endif>
    @if($help)<p class="form-text" id="{{ $fieldId }}-help">{{ $help }}</p>@endif
    @error($name)<p class="invalid-feedback d-block" id="{{ $fieldId }}-error">{{ $message }}</p>@enderror
</div>

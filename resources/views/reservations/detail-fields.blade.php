{{--
    Inputs ng naka-save na request details ($fields: rows ng DetailFormPresenter), shared ng office at
    resident form.
--}}
@foreach($fields as $field)
    <div class="rr-question">
        <label class="form-label" for="{{ $field['id'] }}">{{ $field['label'] }} <span @class(['rv-tag', 'is-required' => $field['required']])>{{ $field['required'] ? 'Required' : 'Optional' }}</span></label>
        @if($field['type'] === 'dropdown')
            <select id="{{ $field['id'] }}" name="details[{{ $field['key'] }}]" @class(['form-select', 'is-invalid' => $errors->has('details.'.$field['key'])]) @required($field['required']) aria-describedby="{{ $field['id'] }}-note">
                <option value="">Choose an option</option>
                @foreach($field['options'] as $option)<option value="{{ $option }}" @selected($field['input'] === $option)>{{ $option }}</option>@endforeach
            </select>
        @else
            <input id="{{ $field['id'] }}" name="details[{{ $field['key'] }}]" value="{{ $field['input'] }}" type="{{ $field['type'] }}" @class(['form-control', 'is-invalid' => $errors->has('details.'.$field['key'])]) @required($field['required']) aria-describedby="{{ $field['id'] }}-note"
                @if($field['type'] === 'text') maxlength="{{ $field['max'] }}" @elseif($field['type'] === 'number') step="any" min="{{ $field['from'] }}" max="{{ $field['to'] }}" @endif>
        @endif
        <div id="{{ $field['id'] }}-note">
            @error('details.'.$field['key'])<p class="invalid-feedback d-block" role="alert">{{ $message }}</p>@enderror
            @if($field['before'] !== null)<p class="form-text mb-0">Saved now: {{ $field['before'] }}</p>@endif
        </div>
    </div>
@endforeach

{{--
    File input ng isang requirement. Ang $sent ay ang file na naipasa na, kung mayroon; papalitan ito kapag
    pumili ng bago.
--}}
<div @class(['rr-upload', 'is-invalid' => $errors->has('attachments.'.$requirement->id)]) data-upload-tile>
    <div class="rr-upload-label">
        <label class="form-label" for="requirement-file-{{ $requirement->id }}">{{ $requirement->name }}</label>
        <span @class(['rv-tag', 'is-required' => $requirement->is_required])>{{ $requirement->is_required ? 'Required' : 'Optional' }}</span>
    </div>
    @if($requirement->description)<p class="rr-upload-hint">{{ $requirement->description }}</p>@endif
    @if($sent)<p class="rr-upload-sent"><x-app-icon name="check"/><span>Sent: {{ $sent->original_filename }}</span></p>@endif
    <div class="rr-drop" data-upload-drop>
        <input id="requirement-file-{{ $requirement->id }}" name="attachments[{{ $requirement->id }}]" type="file" class="rr-drop-input @error('attachments.'.$requirement->id) is-invalid @enderror" accept=".pdf,.jpg,.jpeg,.png" @required($requirement->is_required && ! $sent) aria-describedby="upload-help file-error-{{ $requirement->id }}" data-upload-input>
        <span class="rr-drop-empty" data-upload-empty>
            <span class="rr-drop-icon" aria-hidden="true"><x-app-icon name="upload"/></span>
            <span><b class="rr-drop-tap">{{ $sent ? 'Tap to replace it' : 'Tap to choose a file' }}</b><b class="rr-drop-drag">{{ $sent ? 'Drag a new file here or browse' : 'Drag a file here or browse' }}</b><small>PDF, JPG or PNG · up to 5 MB</small></span>
        </span>
        <span class="rr-drop-file" data-upload-file hidden>
            <span class="rr-drop-icon is-done" aria-hidden="true"><x-app-icon name="check"/></span>
            <span class="min-w-0"><b data-upload-name></b><small data-upload-size></small></span>
        </span>
    </div>
    <div class="rr-upload-actions" data-upload-actions hidden>
        <label class="btn btn-ghost btn-sm" for="requirement-file-{{ $requirement->id }}"><x-app-icon name="refresh"/>Replace</label>
        <button type="button" class="btn btn-ghost btn-sm sv-danger-link" data-upload-remove><x-app-icon name="trash"/>Remove</button>
    </div>
    @error('attachments.'.$requirement->id)<p id="file-error-{{ $requirement->id }}" class="invalid-feedback d-block" role="alert">{{ $message }}</p>@else<span id="file-error-{{ $requirement->id }}"></span>@enderror
</div>

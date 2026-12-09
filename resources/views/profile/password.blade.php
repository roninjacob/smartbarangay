{{-- Change password (06H). Passwords are never refilled after an error; errors use the passwordChange bag. --}}
@php($passwordErrors = $errors->passwordChange)
<x-ui.card class="pf-section is-password" title="Change password" heading-id="password-heading" subtitle="You stay signed in here. Other phones and computers are signed out.">
    <x-slot:actions><span class="pf-section-icon" aria-hidden="true"><x-app-icon name="lock"/></span></x-slot:actions>
    <form method="POST" action="{{ route($profileRoutePrefix.'.password.update') }}" class="pf-password" data-password-change>
        @csrf
        @method('PUT')
        <div class="pf-fields">
            @foreach([
                ['current_password', 'Current password', 'current-password'],
                ['password', 'New password', 'new-password'],
                ['password_confirmation', 'Confirm new password', 'new-password'],
            ] as [$name, $label, $autocomplete])
                @php($fieldError = $passwordErrors->first($name))
                <div @class(['pf-field', 'is-wide' => $name === 'current_password'])>
                    <label class="form-label" for="pw-{{ $name }}">{{ $label }}</label>
                    <div class="password-field">
                        <input id="pw-{{ $name }}" name="{{ $name }}" type="password" @class(['form-control', 'is-invalid' => $fieldError])
                            autocomplete="{{ $autocomplete }}" maxlength="72" required
                            @if($fieldError) aria-invalid="true" @endif
                            @if($fieldError || $name === 'password') aria-describedby="{{ trim(($name === 'password' ? 'pw-rules ' : '').($fieldError ? 'pw-'.$name.'-error' : '')) }}" @endif>
                        <button type="button" class="password-toggle" data-password-toggle="pw-{{ $name }}" aria-controls="pw-{{ $name }}" aria-label="Show {{ strtolower($label) }}" aria-pressed="false" hidden>Show</button>
                    </div>
                    @if($fieldError)<p class="invalid-feedback d-block" id="pw-{{ $name }}-error">{{ $fieldError }}</p>@endif
                </div>
            @endforeach
        </div>
        <div class="pf-password-strength" data-password-strength hidden>
            <span class="pf-strength-bar" aria-hidden="true"><span data-password-meter></span></span>
            <span class="pf-strength-label" data-password-strength-label aria-live="polite"></span>
        </div>
        <ul class="pf-password-rules" id="pw-rules" aria-label="Password rules">
            <li data-password-rule="length"><x-app-icon name="check"/>At least 8 characters</li>
            <li data-password-rule="letters"><x-app-icon name="check"/>At least one letter</li>
            <li data-password-rule="numbers"><x-app-icon name="check"/>At least one number</li>
            <li data-password-rule="different"><x-app-icon name="check"/>Different from your current password</li>
            <li data-password-rule="match"><x-app-icon name="check"/>Both new passwords match</li>
        </ul>
        <div class="pf-actions"><button type="submit" class="btn btn-primary" data-saving-label="Changing password…"><x-app-icon name="lock"/>Change password</button></div>
    </form>
</x-ui.card>

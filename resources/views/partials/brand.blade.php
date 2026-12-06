{{-- App brand: the Bahay Check mark drawn inline from tokens (so it follows light/dark) and the live wordmark.
     Public pages use <x-brand-mark/>, which loads public/images/smartbarangay-mark.svg. --}}
<a class="brand-lockup" href="{{ route(auth()->user()->role->value.'.home') }}" aria-label="SmartBarangay, Barangay Calayo, Nasugbu: dashboard">
    <svg class="brand-icon" viewBox="0 0 64 64" width="40" height="40" aria-hidden="true" focusable="false">
        <rect width="64" height="64" rx="16" style="fill:var(--ds-logo-tile)"/>
        <path d="M14 31 32 16l18 15M19 30v15h26V30" fill="none" style="stroke:var(--ds-logo-line)" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/>
        <path d="m25.5 36.5 5 5 9-10" fill="none" style="stroke:var(--ds-logo-mark)" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/>
        <path d="M12 53c5-3.5 9-3.5 13.3 0s8.7 3.5 13.4 0 8.7-3.5 13.3 0" fill="none" style="stroke:var(--ds-logo-wave)" stroke-width="3.2" stroke-linecap="round"/>
    </svg>
    <span class="brand-text">
        <span class="brand-name"><span class="brand-smart">Smart</span>Barangay</span>
        <span class="brand-location">Barangay Calayo · Nasugbu</span>
    </span>
</a>

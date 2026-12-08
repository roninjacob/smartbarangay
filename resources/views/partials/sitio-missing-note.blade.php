{{-- Non-blocking: shown to a resident without a chosen sitio once the office has set up the sitio list. Booking is not blocked. --}}
@if($needsSitio)
    <div class="pf-note is-info" role="note" data-sitio-missing-note>
        <span class="pf-note-icon" aria-hidden="true"><x-app-icon name="pin"/></span>
        <p>Choose your sitio in your profile so your address is complete.
        @unless(request()->routeIs('resident.profile.*'))<a href="{{ route('resident.profile.edit') }}#address-heading">Open profile</a>@endunless</p>
    </div>
@endif

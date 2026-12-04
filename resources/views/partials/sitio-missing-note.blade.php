{{-- Non-blocking: shown to a resident without a chosen sitio once the office has set up the sitio list. Booking is not blocked. --}}
@if($needsSitio)
    <div class="alert alert-info" role="note" data-sitio-missing-note>
        Choose your sitio in your profile so your address is complete.
        @unless(request()->routeIs('resident.profile.*'))<a class="alert-link" href="{{ route('resident.profile.edit') }}#personal-heading">Open profile</a>@endunless
    </div>
@endif

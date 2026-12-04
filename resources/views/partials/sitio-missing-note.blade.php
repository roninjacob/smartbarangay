{{-- Non-blocking: shown to a resident without a chosen sitio once the office has set up the sitio list. Booking is not blocked.
     One query: an active sitio exists AND this resident has no chosen sitio. --}}
@if($resident->role === \App\Enums\UserRole::Resident && \App\Models\Sitio::where('is_active', true)
    ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('resident_profiles')->where('resident_profiles.user_id', $resident->id)->whereNotNull('resident_profiles.sitio_id'))
    ->exists())
    <div class="alert alert-info" role="note" data-sitio-missing-note>
        Choose your sitio in your profile so your address is complete.
        @unless(request()->routeIs('resident.profile.*'))<a class="alert-link" href="{{ route('resident.profile.edit') }}#personal-heading">Open profile</a>@endunless
    </div>
@endif

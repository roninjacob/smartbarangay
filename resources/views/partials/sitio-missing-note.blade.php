{{--
    Hindi nagba-block: para sa resident na wala pang sitio kapag may sitio list na ang office. Hindi
    hinaharangan ang booking.
--}}
@if($needsSitio)
    <div class="pf-note is-info" role="note" data-sitio-missing-note>
        <span class="pf-note-icon" aria-hidden="true"><x-app-icon name="pin"/></span>
        <p>Choose your sitio in your profile so your address is complete.
        @unless(request()->routeIs('resident.profile.*'))<a href="{{ route('resident.profile.edit') }}#address-heading">Open profile</a>@endunless</p>
    </div>
@endif

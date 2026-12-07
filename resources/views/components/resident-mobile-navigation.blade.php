@props(['user', 'picture' => null])
{{-- Resident bottom bar on phones (mockup .ph-nav): the same destinations as the sidebar. "Account" opens the
     account menu (profile, settings, public website, logout). --}}
@php($links = [
    ['label' => 'Home', 'route' => 'resident.home', 'active' => 'resident.home', 'icon' => 'dashboard'],
    ['label' => 'My Requests', 'route' => 'resident.reservations.index', 'active' => ['resident.reservations.*', 'resident.request-status.*'], 'icon' => 'document'],
    ['label' => 'QR tickets', 'route' => 'resident.qr-tickets.index', 'active' => 'resident.qr-tickets.*', 'icon' => 'qr'],
])
<nav class="resident-mobile-nav" aria-label="Resident quick navigation">
    @foreach($links as $link)
        <a href="{{ route($link['route']) }}" @class(['resident-mobile-link', 'is-current' => request()->routeIs($link['active'])]) @if(request()->routeIs($link['active'])) aria-current="page" @endif><x-app-icon :name="$link['icon']"/><span>{{ $link['label'] }}</span></a>
    @endforeach
    <x-account-menu :user="$user" role-label="Resident" :picture="$picture" placement="tabbar"/>
</nav>

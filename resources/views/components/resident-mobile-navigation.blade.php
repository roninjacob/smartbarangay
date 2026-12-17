@props(['user', 'picture' => null])
{{-- Resident bottom bar on phones and tablets: the same destinations as the sidebar, with New request raised in the
     middle under the thumb. "Account" opens the account menu (profile, settings, public website, logout). --}}
@php($links = [
    ['label' => 'Home', 'route' => 'resident.home', 'active' => 'resident.home', 'icon' => 'dashboard'],
    ['label' => 'My Requests', 'route' => 'resident.reservations.index', 'active' => [
        'resident.reservations.index', 'resident.reservations.show', 'resident.reservations.edit', 'resident.reservations.document-preview.*', 'resident.reservations.generated.*',
    ], 'icon' => 'document'],
    ['label' => 'New', 'route' => 'resident.reservations.create', 'active' => [
        'resident.reservations.create', 'resident.reservations.requirements*', 'resident.reservations.schedule*', 'resident.reservations.confirm',
    ], 'icon' => 'plus', 'raised' => true],
    ['label' => 'QR tickets', 'route' => 'resident.qr-tickets.index', 'active' => 'resident.qr-tickets.*', 'icon' => 'qr'],
])
<nav class="resident-mobile-nav" aria-label="Resident quick navigation">
    @foreach($links as $link)
        <a href="{{ route($link['route']) }}" @class(['resident-mobile-link', 'is-current' => request()->routeIs($link['active']), 'is-new' => $link['raised'] ?? false]) @if(request()->routeIs($link['active'])) aria-current="page" @endif>@if($link['raised'] ?? false)<span class="resident-mobile-new" aria-hidden="true"><x-app-icon :name="$link['icon']"/></span><span>New<span class="visually-hidden"> request</span></span>@else<x-app-icon :name="$link['icon']"/><span>{{ $link['label'] }}</span>@endif</a>
    @endforeach
    <x-account-menu :user="$user" role-label="Resident" :picture="$picture" placement="tabbar"/>
</nav>

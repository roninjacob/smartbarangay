@props(['user', 'roleLabel', 'picture' => null, 'placement' => 'topbar'])
{{-- The account menu, opened by the topbar avatar and by the sidebar user card (the same links in both):
     who is signed in, Profile / Account Settings, Settings, the public website and Logout. --}}
@php
    $prefix = $user->role->value;
    $inSidebar = $placement === 'sidebar';
    $avatar = $picture ? '<img src="'.e($picture).'" alt="">' : e($user->initials());
@endphp
<div @class(['dropdown app-account-menu', 'dropup' => $inSidebar, 'is-sidebar' => $inSidebar])>
    @if($inSidebar)
        <button type="button" class="app-sidebar-user" data-bs-toggle="dropdown" aria-expanded="false" data-account-menu-button>
            <span class="app-avatar" aria-hidden="true">{!! $avatar !!}</span>
            <span class="app-sidebar-user-text"><strong>{{ $user->name }}</strong><small>{{ $roleLabel }}</small></span>
            <x-app-icon name="chevron" class="app-sidebar-user-chevron"/>
            <span class="visually-hidden">Open the account menu</span>
        </button>
    @else
        <button type="button" class="app-user-button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Account menu for {{ $user->name }}" data-account-menu-button>
            <span class="app-avatar" aria-hidden="true">{!! $avatar !!}</span>
        </button>
    @endif
    <div @class(['dropdown-menu app-account-dropdown', 'dropdown-menu-end' => ! $inSidebar])>
        <div class="app-account-head">
            <span class="app-avatar" aria-hidden="true">{!! $avatar !!}</span>
            <span class="min-w-0"><strong>{{ $user->name }}</strong><small>{{ $user->email }}</small><small>{{ $roleLabel }} account</small></span>
        </div>
        <ul class="list-unstyled mb-0">
            <li><a @class(['dropdown-item', 'is-current' => request()->routeIs($prefix.'.profile.*')]) href="{{ route($prefix.'.profile.edit') }}" @if(request()->routeIs($prefix.'.profile.*')) aria-current="page" @endif><x-app-icon name="account"/>Profile / Account Settings</a></li>
            <li><a @class(['dropdown-item', 'is-current' => request()->routeIs($prefix.'.settings.*')]) href="{{ route($prefix.'.settings.edit') }}" @if(request()->routeIs($prefix.'.settings.*')) aria-current="page" @endif><x-app-icon name="services"/>Settings</a></li>
            <li><a class="dropdown-item" href="{{ route('home') }}"><x-app-icon name="globe"/>Public website</a></li>
            <li class="app-account-logout">
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="dropdown-item app-logout"><x-app-icon name="logout"/>Logout</button>
                </form>
            </li>
        </ul>
    </div>
</div>

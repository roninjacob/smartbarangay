@props(['groups', 'roleLabel'])
{{--
    Sidebar navigation galing sa config/navigation.php. Puwedeng may 'active' (route patterns na nagmamarka ng
    current), 'children' (submenu) o 'live' (nag-a-update ang number bawat 30 segundo) ang item.
--}}
<nav class="app-navigation" aria-label="{{ $roleLabel }} navigation">
    @foreach($groups as $heading => $items)
        <div class="app-nav-group">
            <p class="app-nav-heading">{{ $heading }}</p>
            <ul class="list-unstyled mb-0">
                @foreach($items as $item)
                    <li>
                        @if(isset($item['children']))
                            @php($groupCurrent = request()->routeIs($item['active']))
                            <details class="app-nav-submenu" @if($groupCurrent) open @endif>
                                <summary @class(['app-nav-link', 'is-within' => $groupCurrent])>
                                    <span class="app-nav-icon" aria-hidden="true"><x-app-icon :name="$item['icon']"/></span><span class="app-nav-label">{{ $item['label'] }}</span>
                                    <x-app-icon name="chevron" class="app-nav-chevron"/>
                                </summary>
                                <ul class="list-unstyled mb-0 app-nav-children">
                                    @foreach($item['children'] as $child)
                                        @php($childCurrent = request()->routeIs($child['route']))
                                        <li><a href="{{ route($child['route']) }}" @class(['app-nav-link', 'app-nav-child', 'is-current' => $childCurrent]) @if($childCurrent) aria-current="page" @endif data-app-nav-link><span class="app-nav-label">{{ $child['label'] }}</span></a></li>
                                    @endforeach
                                </ul>
                            </details>
                        @else
                            @php($current = request()->routeIs($item['active'] ?? $item['route']))
                            <a href="{{ route($item['route']) }}" @class(['app-nav-link', 'is-current' => $current]) @if($current) aria-current="page" @endif data-app-nav-link @isset($item['live']) data-nav-live="{{ $item['live'] }}" @endisset>
                                <span class="app-nav-icon" aria-hidden="true"><x-app-icon :name="$item['icon']"/></span><span class="app-nav-label">{{ $item['label'] }}</span>
                                @if($badge = ($navBadges ?? [])[$item['route']] ?? null)<span class="app-nav-badge" data-nav-badge><span aria-hidden="true">{{ $badge['count'] > 99 ? '99+' : $badge['count'] }}</span><span class="visually-hidden">, {{ $badge['label'] }}</span></span>@endif
                            </a>
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>
    @endforeach
</nav>

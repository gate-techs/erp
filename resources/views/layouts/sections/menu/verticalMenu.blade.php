@php
use Illuminate\Support\Facades\Route;
@endphp
<aside id="layout-menu" class="layout-menu menu-vertical menu bg-menu-theme">

    <!-- ! Hide app brand if navbar-full -->
    <div class="app-brand demo">
        <a href="{{url('/')}}" class="app-brand-link">
            <span class="app-brand-logo demo">
                <img src="{{ $globalSetting?->favicon_url ?? asset('assets/img/favicon/favicon.ico') }}" alt="{{ $globalSetting?->site_name ?? config('variables.templateName') }}" style="max-height: 40px; max-width: 40px; object-fit: contain;">
            </span>
            <span class="app-brand-text demo menu-text fw-bold ms-2">{{ $globalSetting?->site_name ?? config('variables.templateName') }}</span>
        </a>

        <a href="javascript:void(0);" class="layout-menu-toggle menu-link text-large ms-auto d-flex align-items-center justify-content-center" aria-label="{{ __('Toggle Menu') }}" title="{{ __('Toggle Menu') }}">
            <i class="icon-base bx bx-radio-circle-marked icon-sm d-none d-xl-inline-block align-middle layout-menu-toggle-icon"></i>
        </a>
    </div>

    <div class="menu-divider mt-0"></div>
    <div class="menu-inner-shadow"></div>

    @php
    $currentRouteName = Route::currentRouteName() ?? '';
    $activePath = \App\Helpers\MenuHelper::getActiveIndexPath($menuData[0]->menu ?? [], $currentRouteName);
    @endphp

    <ul class="menu-inner py-1">
        @foreach ($menuData[0]->menu as $menu)
        @if (\App\Helpers\MenuHelper::isItemVisible($menu))

        {{-- adding active and open class if child is active --}}

        {{-- menu headers --}}
        @if (isset($menu->menuHeader))
        <li class="menu-header small text-uppercase">
            <span class="menu-header-text">{{ __($menu->menuHeader) }}</span>
        </li>
        @else

        {{-- active menu method --}}
        @php
        $isCurrentActive = !empty($activePath) && $activePath[0] === $loop->index;
        $activeClass = $isCurrentActive ? (isset($menu->submenu) ? 'active open' : 'active') : null;
        $activeSubPath = $isCurrentActive ? array_slice($activePath, 1) : [];
        @endphp

        {{-- main menu --}}
        <li class="menu-item {{$activeClass}}">
            <a href="{{ isset($menu->url) ? url($menu->url) : 'javascript:void(0);' }}" class="{{ isset($menu->submenu) ? 'menu-link menu-toggle' : 'menu-link' }}" @if(isset($menu->name)) data-menu-tooltip="{{ __($menu->name) }}" @endif @if (isset($menu->target) and !empty($menu->target)) target="_blank" @endif>
                @isset($menu->icon)
                <i class="{{ $menu->icon }}"></i>
                @endisset
                <div>{{ isset($menu->name) ? __($menu->name) : '' }}</div>
                @isset($menu->badge)
                <div class="badge rounded-pill bg-{{ $menu->badge[0] }} text-uppercase ms-auto">{{ $menu->badge[1] }}</div>
                @endisset
            </a>

            {{-- submenu --}}
            @isset($menu->submenu)
            @include('layouts.sections.menu.submenu',['menu' => $menu->submenu, 'activeSubPath' => $activeSubPath])
            @endisset
        </li>
        @endif
        @endif
        @endforeach
    </ul>

</aside>

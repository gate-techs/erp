@php
$currentRouteName = \Illuminate\Support\Facades\Route::currentRouteName() ?? '';
$resolvedSubPath = $activeSubPath ?? \App\Helpers\MenuHelper::getActiveIndexPath(is_array($menu ?? null) ? $menu : [], $currentRouteName);
@endphp

<ul class="menu-sub">
  @if (isset($menu))
    @foreach ($menu as $submenu)
    @if (\App\Helpers\MenuHelper::isItemVisible($submenu))

    @if (isset($submenu->menuHeader))
      <li class="menu-header small text-uppercase">
        <span class="menu-header-text">{{ __($submenu->menuHeader) }}</span>
      </li>
    @else
    {{-- active menu method --}}
    @php
      $isCurrentActive = !empty($resolvedSubPath) && $resolvedSubPath[0] === $loop->index;
      $activeClass = $isCurrentActive ? (isset($submenu->submenu) ? 'active open' : 'active') : null;
      $nextSubPath = $isCurrentActive ? array_slice($resolvedSubPath, 1) : [];
    @endphp

      <li class="menu-item {{$activeClass}}">
        <a href="{{ isset($submenu->url) ? url($submenu->url) : 'javascript:void(0)' }}" class="{{ isset($submenu->submenu) ? 'menu-link menu-toggle' : 'menu-link' }}" @if(isset($submenu->name)) data-menu-tooltip="{{ __($submenu->name) }}" @endif @if (isset($submenu->target) and !empty($submenu->target)) target="_blank" @endif>
          @if (isset($submenu->icon))
          <i class="{{ $submenu->icon }}"></i>
          @endif
          <div>{{ isset($submenu->name) ? __($submenu->name) : '' }}</div>
          @isset($submenu->badge)
            <div class="badge rounded-pill bg-{{ $submenu->badge[0] }} text-uppercase ms-auto">{{ $submenu->badge[1] }}</div>
          @endisset
        </a>

        {{-- submenu --}}
        @if (isset($submenu->submenu))
          @include('layouts.sections.menu.submenu',['menu' => $submenu->submenu, 'activeSubPath' => $nextSubPath])
        @endif
      </li>
    @endif
    @endif
    @endforeach
  @endif
</ul>

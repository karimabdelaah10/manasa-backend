<!doctype html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex">
  <title>@yield('title', 'لوحة التحكم') · رتّل</title>
  <link rel="icon" href="{{ asset('favicon.png') }}">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@400;500;600;700&family=Reem+Kufi:wght@500;600;700&display=swap">
  <link rel="stylesheet" href="{{ asset('css/dashboard.css') }}?v={{ filemtime(public_path('css/dashboard.css')) }}">
  <script>
    /* the loader is up before the first paint when arriving from another dashboard page, or on the first open */
    (function () {
      try {
        var r = document.documentElement, nv = sessionStorage.getItem('manasa:nav');
        if (nv) { r.classList.add('is-entering'); r.dataset.navFrom = nv; sessionStorage.removeItem('manasa:nav'); }
        else if (!sessionStorage.getItem('manasa:dash-seen')) r.classList.add('is-entering');
        sessionStorage.setItem('manasa:dash-seen', '1');
      } catch (e) {}
    })();
  </script>
</head>
<body>
<div class="loader" aria-hidden="true">
  <div class="symbols-layer" data-symbols="loader" data-density=".7"></div>
  <div class="loader-logo"><i class="loader-frame"></i><i class="loader-art"></i></div>
  <p class="loader-count"><b data-loader-num>٠</b>٪</p>
</div>
@auth
  @php
    $openCount = \App\Models\RegistrationRequest::whereIn('status', ['pending', 'needs_info'])->count();
    $alertCount = \App\Models\Alert::openFor(auth()->user())->count();
  @endphp
  <div class="shell">
    <aside class="side" id="side">
      <div class="symbols-layer side-symbols" data-symbols="side" data-density=".45"></div>
      <a class="brand" href="{{ route('dashboard.home') }}">
        @include('dashboard.partials.logo', ['class' => 'logo-sm'])
        <span><b>رتّل</b><small>لوحة التحكم</small></span>
      </a>
      <nav class="nav">
        <a href="{{ route('dashboard.home') }}" @class(['on' => request()->routeIs('dashboard.home')])>
          <svg viewBox="0 0 24 24"><path d="M4 11l8-7 8 7v9a1 1 0 0 1-1 1h-5v-6h-4v6H5a1 1 0 0 1-1-1z"/></svg>الرئيسية</a>
        <a href="{{ route('dashboard.applications.index') }}" @class(['on' => request()->routeIs('dashboard.applications.*')])>
          <svg viewBox="0 0 24 24"><path d="M7 3h7l5 5v13H7zM14 3v5h5M10 13h6M10 17h4"/></svg>طلبات الالتحاق
          @if($openCount > 0)
            <em class="badge">{{ $openCount }}</em>
          @endif
        </a>
        <a href="{{ route('dashboard.teachers.index') }}" @class(['on' => request()->routeIs('dashboard.teachers.*')])>
          <svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="3.5"/><path d="M3 20c0-3.3 2.7-6 6-6s6 2.7 6 6M16 4a3.5 3.5 0 0 1 0 7M21 20c0-2.6-1.6-4.8-4-5.6"/></svg>المعلمون</a>
        <a href="{{ route('dashboard.students.index') }}" @class(['on' => request()->routeIs('dashboard.students.*')])>
          <svg viewBox="0 0 24 24"><path d="M3 9l9-4 9 4-9 4zM7 11.2V16c0 1.2 2.2 2.5 5 2.5s5-1.3 5-2.5v-4.8M21 9v5"/></svg>الطلاب</a>
        @if(auth()->user()->isSuperAdmin())
          <a href="{{ route('dashboard.admins.index') }}" @class(['on' => request()->routeIs('dashboard.admins.*')])>
            <svg viewBox="0 0 24 24"><path d="M12 3l7 3v5c0 4.4-3 8.3-7 10-4-1.7-7-5.6-7-10V6zM9 12l2.2 2.2L15.5 10"/></svg>الأدمنز</a>
          <a href="{{ route('dashboard.countries.index') }}" @class(['on' => request()->routeIs('dashboard.countries.*')])>
            <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3.2 3 14.8 0 18M12 3c-3 3.2-3 14.8 0 18"/></svg>الدول</a>
        @endif
        <a href="{{ route('dashboard.councils.index') }}" @class(['on' => request()->routeIs('dashboard.councils.*')])>
          <svg viewBox="0 0 24 24"><path d="M4 6h16M4 12h16M4 18h10"/></svg>المجالس</a>
        <a href="{{ route('dashboard.halaqas.index') }}" @class(['on' => request()->routeIs('dashboard.halaqas.*')])>
          <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>الحلقات
          @if($alertCount > 0)
            <em class="badge">{{ $alertCount }}</em>
          @endif
        </a>
        <a href="{{ route('dashboard.teacher-accounts.index') }}" @class(['on' => request()->routeIs('dashboard.teacher-accounts.*')])>
          <svg viewBox="0 0 24 24"><path d="M3 7h18v12H3zM3 11h18M7 15h3"/></svg>حسابات المعلمين</a>
      </nav>
      <div class="me">
        <span class="av">{{ mb_substr(auth()->user()->name, 0, 1) }}</span>
        <span><b>{{ auth()->user()->name }}</b><small>{{ auth()->user()->isSuperAdmin() ? 'سوبر أدمن' : 'أدمن' }}</small></span>
        <a class="icon" href="{{ route('dashboard.password.edit') }}" title="تغيير كلمة السر" aria-label="تغيير كلمة السر"><svg viewBox="0 0 24 24"><circle cx="8" cy="15" r="4"/><path d="M11 12l9-9M16 7l3 3M14 9l2 2"/></svg></a>
        <form method="post" action="{{ route('dashboard.logout') }}">@csrf
          <button class="icon" title="تسجيل الخروج" aria-label="تسجيل الخروج"><svg viewBox="0 0 24 24"><path d="M15 4h4v16h-4M10 8l-4 4 4 4M6 12h10"/></svg></button>
        </form>
      </div>
    </aside>
    {{-- phones: sticky deep top bar (the side panel is hidden there) --}}
    <header class="app-top" data-app-top>
      <div class="symbols-layer top-symbols" data-symbols="top" data-density=".5" aria-hidden="true"></div>
      <a class="top-brand" href="{{ route('dashboard.home') }}" aria-label="الرئيسية">@include('dashboard.partials.logo', ['class' => 'logo-sm'])</a>
      <span class="top-title">@yield('heading')</span>
      <span class="av" aria-hidden="true">{{ mb_substr(auth()->user()->name, 0, 1) }}</span>
    </header>
    <div class="main">
      <div class="symbols-layer page-symbols" data-symbols="page" data-density=".5" aria-hidden="true"></div>
      <header @class(['top', 'top--bare' => ! ($__env->hasSection('crumb') || $__env->hasSection('actions'))])>
        <div>
          @hasSection('crumb')<div class="crumb">@yield('crumb')</div>@endif
          <h1 @class(['keep' => $__env->hasSection('keep_heading')])>@yield('heading')</h1>
        </div>
        <div class="top-end">@yield('actions')</div>
      </header>
      @if(session('status'))<div class="flash ok">{{ session('status') }}</div>@endif
      @if($errors->any())<div @class(['flash', 'err', 'in-sheet' => $__env->hasSection('errors_in_sheet')])>{{ $errors->first() }}</div>@endif
      <main>@yield('content')</main>
    </div>
  </div>
  {{-- phones: floating tab bar + the full "المزيد" menu (same pattern as manasa-frontend) --}}
  <nav class="tabbar" aria-label="التنقل" data-tabbar>
    <a class="tab" href="{{ route('dashboard.home') }}" @if(request()->routeIs('dashboard.home')) aria-current="page" @endif>
      <svg viewBox="0 0 24 24"><path d="M4 11l8-7 8 7v9a1 1 0 0 1-1 1h-5v-6h-4v6H5a1 1 0 0 1-1-1z"/></svg>الرئيسية</a>
    <a class="tab" href="{{ route('dashboard.applications.index') }}" @if(request()->routeIs('dashboard.applications.*')) aria-current="page" @endif>
      <span class="tab-ic"><svg viewBox="0 0 24 24"><path d="M7 3h7l5 5v13H7zM14 3v5h5M10 13h6M10 17h4"/></svg>@if($openCount > 0)<em class="tab-badge">{{ $openCount }}</em>@endif</span>طلبات الالتحاق</a>
    <a class="tab" href="{{ route('dashboard.teachers.index') }}" @if(request()->routeIs('dashboard.teachers.*')) aria-current="page" @endif>
      <svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="3.5"/><path d="M3 20c0-3.3 2.7-6 6-6s6 2.7 6 6M16 4a3.5 3.5 0 0 1 0 7M21 20c0-2.6-1.6-4.8-4-5.6"/></svg>المعلمون</a>
    <button class="tab" type="button" aria-expanded="false" aria-controls="mobile-menu" data-menu-toggle>
      <span class="tab-ic"><svg viewBox="0 0 24 24"><circle cx="5" cy="12" r="1.4"/><circle cx="12" cy="12" r="1.4"/><circle cx="19" cy="12" r="1.4"/></svg>@if($alertCount > 0)<em class="tab-badge">{{ $alertCount }}</em>@endif</span>المزيد</button>
  </nav>
  <div class="mobile-menu" id="mobile-menu" data-mobile-menu>
    <ul>
      <li><a href="{{ route('dashboard.home') }}">الرئيسية<svg viewBox="0 0 24 24"><path d="M15 6l-6 6 6 6"/></svg></a></li>
      <li><a href="{{ route('dashboard.applications.index') }}"><span>طلبات الالتحاق@if($openCount > 0) <em class="badge">{{ $openCount }}</em>@endif</span><svg viewBox="0 0 24 24"><path d="M15 6l-6 6 6 6"/></svg></a></li>
      <li><a href="{{ route('dashboard.teachers.index') }}">المعلمون<svg viewBox="0 0 24 24"><path d="M15 6l-6 6 6 6"/></svg></a></li>
      <li><a href="{{ route('dashboard.students.index') }}">الطلاب<svg viewBox="0 0 24 24"><path d="M15 6l-6 6 6 6"/></svg></a></li>
      @if(auth()->user()->isSuperAdmin())
        <li><a href="{{ route('dashboard.admins.index') }}">الأدمنز<svg viewBox="0 0 24 24"><path d="M15 6l-6 6 6 6"/></svg></a></li>
        <li><a href="{{ route('dashboard.countries.index') }}">الدول<svg viewBox="0 0 24 24"><path d="M15 6l-6 6 6 6"/></svg></a></li>
      @endif
      <li><a href="{{ route('dashboard.councils.index') }}">المجالس<svg viewBox="0 0 24 24"><path d="M15 6l-6 6 6 6"/></svg></a></li>
      <li><a href="{{ route('dashboard.halaqas.index') }}"><span>الحلقات@if($alertCount > 0) <em class="badge">{{ $alertCount }}</em>@endif</span><svg viewBox="0 0 24 24"><path d="M15 6l-6 6 6 6"/></svg></a></li>
      <li><a href="{{ route('dashboard.teacher-accounts.index') }}">حسابات المعلمين<svg viewBox="0 0 24 24"><path d="M15 6l-6 6 6 6"/></svg></a></li>
      <li><a href="{{ route('dashboard.password.edit') }}">تغيير كلمة السر<svg viewBox="0 0 24 24"><path d="M15 6l-6 6 6 6"/></svg></a></li>
    </ul>
    <div class="menu-actions">
      <div class="mm-user">
        <span class="av">{{ mb_substr(auth()->user()->name, 0, 1) }}</span>
        <span><b>{{ auth()->user()->name }}</b><small>{{ auth()->user()->isSuperAdmin() ? 'سوبر أدمن' : 'أدمن' }}</small></span>
      </div>
      <form method="post" action="{{ route('dashboard.logout') }}">@csrf
        <button class="btn ghost-deep wide">تسجيل الخروج</button>
      </form>
    </div>
  </div>
@else
  @yield('content')
@endauth
@php $fx = fn ($f) => asset('js/fx/'.$f).'?v='.filemtime(public_path('js/fx/'.$f)); @endphp
<script src="{{ $fx('gsap.min.js') }}"></script>
<script src="{{ $fx('transitions.js') }}"></script>
<script src="{{ $fx('logo-waves.js') }}"></script>
<script src="{{ $fx('pageturn.js') }}"></script>
<script src="{{ $fx('symbols.js') }}"></script>
<script src="{{ $fx('sparkle.js') }}"></script>
<script src="{{ $fx('dashboard.js') }}"></script>
</body>
</html>

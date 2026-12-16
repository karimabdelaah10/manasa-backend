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
          @if(($openCount = \App\Models\RegistrationRequest::whereIn('status', ['pending', 'needs_info'])->count()) > 0)
            <em class="badge">{{ $openCount }}</em>
          @endif
        </a>
        <span class="nav-soon"><svg viewBox="0 0 24 24"><path d="M4 6h16M4 12h16M4 18h10"/></svg>المجالس <i>قريبًا</i></span>
        <span class="nav-soon"><svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="3.5"/><path d="M3 20c0-3.3 2.7-6 6-6s6 2.7 6 6M16 4a3.5 3.5 0 0 1 0 7M21 20c0-2.6-1.6-4.8-4-5.6"/></svg>المعلمون <i>قريبًا</i></span>
        <span class="nav-soon"><svg viewBox="0 0 24 24"><path d="M3 7h18v12H3zM3 11h18M7 15h3"/></svg>الحسابات <i>قريبًا</i></span>
      </nav>
      <div class="me">
        <span class="av">{{ mb_substr(auth()->user()->name, 0, 1) }}</span>
        <span><b>{{ auth()->user()->name }}</b><small>{{ auth()->user()->isSuperAdmin() ? 'سوبر أدمن' : 'أدمن' }}</small></span>
        <form method="post" action="{{ route('dashboard.logout') }}">@csrf
          <button class="icon" title="تسجيل الخروج" aria-label="تسجيل الخروج"><svg viewBox="0 0 24 24"><path d="M15 4h4v16h-4M10 8l-4 4 4 4M6 12h10"/></svg></button>
        </form>
      </div>
    </aside>
    <div class="main">
      <div class="symbols-layer page-symbols" data-symbols="page" data-density=".5" aria-hidden="true"></div>
      <header class="top">
        <button class="icon menu" type="button" aria-label="القائمة" onclick="document.body.classList.toggle('nav-open')"><svg viewBox="0 0 24 24"><path d="M4 7h16M4 12h16M4 17h16"/></svg></button>
        <div>
          @hasSection('crumb')<div class="crumb">@yield('crumb')</div>@endif
          <h1>@yield('heading')</h1>
        </div>
        <div class="top-end">@yield('actions')</div>
      </header>
      @if(session('status'))<div class="flash ok">{{ session('status') }}</div>@endif
      @if($errors->any())<div class="flash err">{{ $errors->first() }}</div>@endif
      <main>@yield('content')</main>
    </div>
  </div>
  <div class="scrim" onclick="document.body.classList.remove('nav-open')"></div>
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

@extends('dashboard.layout')
@section('title', 'تسجيل الدخول')
@section('content')
<div class="login">
  <div class="login-art" aria-hidden="true">
    <div class="star"></div>
    <img src="{{ asset('images/logo.webp') }}" alt="">
    <p class="slogan">اقرأ، وارتقِ، ورتّل</p>
  </div>
  <form class="login-card" method="post" action="{{ route('dashboard.login') }}">
    @csrf
    <h1>لوحة التحكم</h1>
    <p class="muted">للإدارة فقط. ادخل برقم موبايلك وكلمة المرور.</p>
    @if($errors->any())<div class="flash err">{{ $errors->first() }}</div>@endif
    <label class="field">
      <span>رقم الموبايل</span>
      <input name="phone" type="tel" inputmode="tel" value="{{ old('phone') }}" required autofocus autocomplete="username" dir="ltr">
    </label>
    <label class="field">
      <span>كلمة المرور</span>
      <input name="password" type="password" required autocomplete="current-password" dir="ltr">
    </label>
    <label class="check"><input type="checkbox" name="remember" value="1"> افتكرني على الجهاز ده</label>
    <button class="btn gold wide">دخول</button>
  </form>
</div>
@endsection

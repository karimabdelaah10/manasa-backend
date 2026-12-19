@extends('dashboard.layout')
@section('title', 'تسجيل الدخول')
@section('content')
<div class="login">
  <div class="login-art" aria-hidden="true">
    <div class="symbols-layer" data-symbols="login" data-density=".8"></div>
    <div class="star"></div>
    @include('dashboard.partials.logo', ['class' => 'logo-lg'])
    <p class="slogan">اقرأ، وارتقِ، ورتّل</p>
  </div>
  <div class="login-col">
  <div class="symbols-layer page-symbols" data-symbols="page" data-density=".5" aria-hidden="true"></div>
  <form class="login-card" method="post" action="{{ route('dashboard.login') }}">
    @csrf
    <h1>لوحة التحكم</h1>
    <p class="muted">للإدارة فقط. ادخل برقم موبايلك وكلمة المرور.</p>
    @if($errors->any())<div class="flash err">{{ $errors->first() }}</div>@endif
    <div class="field">
      <label for="login-phone">رقم الموبايل</label>
      @include('dashboard.partials.phone-input', ['id' => 'login-phone', 'countries' => $countries, 'autofocus' => true, 'autocomplete' => 'username'])
    </div>
    <label class="field">
      <span>كلمة المرور</span>
      <input name="password" type="password" required autocomplete="current-password" dir="ltr">
    </label>
    <label class="check"><input type="checkbox" name="remember" value="1"> افتكرني على الجهاز ده</label>
    <button class="btn gold wide">دخول</button>
  </form>
  </div>
</div>
@endsection

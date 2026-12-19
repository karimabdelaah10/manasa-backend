@extends('dashboard.layout')
@section('title', 'تغيير كلمة السر')
@section('heading', 'تغيير كلمة السر')
@section('content')
<form method="post" class="cn-form pw-form" action="{{ route('dashboard.password.update') }}" autocomplete="off">
  @csrf
  @method('PUT')
  <section class="card">
    <div class="card-head"><h2>كلمة السر</h2></div>
    <label class="field"><span>كلمة السر الحالية</span>
      <input type="password" name="current_password" required autocomplete="current-password"></label>
    <label class="field"><span>كلمة السر الجديدة <small class="muted">8 حروف على الأقل</small></span>
      <input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
    <label class="field"><span>تأكيد كلمة السر الجديدة</span>
      <input type="password" name="password_confirmation" required minlength="8" autocomplete="new-password"></label>
    <p class="muted small">لما تغيّر كلمة السر، أي جلسة تانية مفتوحة بحسابك هتتقفل وتحتاج تسجّل دخول من جديد.</p>
  </section>
  <div class="form-actions">
    <button class="btn gold">حفظ كلمة السر</button>
    <a class="btn ghost" href="{{ route('dashboard.home') }}">رجوع</a>
  </div>
</form>
@endsection

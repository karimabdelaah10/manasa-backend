@extends('dashboard.layout')
@section('title', $title)
@section('crumb')حساب جديد@endsection
@section('heading', $title)
@section('content')
{{-- the password is only in this response: not in the session, the URL, the logs or the database (only its hash is) --}}
<div class="sheet-scrim cred-scrim is-on" aria-hidden="true"></div>
<section class="card cred-sheet" role="alertdialog" aria-labelledby="cred-title" aria-describedby="cred-note" data-cred>
  <span class="sheet-grab" aria-hidden="true"></span>
  <div class="card-head"><h2 id="cred-title">كلمة المرور</h2></div>
  <p class="cred-hint">{{ ($family ?? false) ? 'كلمة مرور واحدة للأسرة كلها (صاحب الحساب والأطفال).' : 'اديها لصاحب الحساب.' }}</p>
  <div class="cred-box">
    <output id="cred-pass" class="cred-pass" dir="ltr" data-cred-pass>{{ $password }}</output>
    <button type="button" class="btn gold" data-copy="#cred-pass" data-copied="اتنسخت ✓">نسخ</button>
  </div>
  <p class="cred-warn" id="cred-note">دي المرة الوحيدة اللي هتشوفها فيها. مش بتتخزن ولا بتتسجّل، ولو ضاعت اعمل «إعادة تعيين كلمة المرور».</p>
  <div class="form-actions">
    <a class="btn ghost" href="{{ $next }}">{{ $nextLabel }}</a>
  </div>
</section>

<section class="card">
  <div class="card-head"><h2>الحسابات</h2></div>
  @foreach($accounts as $a)
    <div class="row-link cred-acc">
      <span class="grow"><b>{{ $a['name'] }}</b><small dir="auto">{{ $a['role'] }} · <span dir="ltr" class="num">{{ $a['phone'] }}</span></small></span>
      @if(! empty($a['number']))<span class="tag">رقم الطالب <b class="num">{{ $a['number'] }}</b></span>@endif
    </div>
  @endforeach
  @if($accounts && collect($accounts)->contains(fn ($a) => ! empty($a['number'])))
    <p class="muted small">الطالب بيسجّل دخول بموبايل الأسرة + رقم الطالب + كلمة المرور.</p>
  @endif
</section>
@endsection

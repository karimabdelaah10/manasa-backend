@extends('dashboard.layout')
@section('title', 'تعطيل '.$country->name_ar)
@section('crumb')<a href="{{ route('dashboard.countries.index') }}">الدول</a> / تعطيل {{ $country->name_ar }}@endsection
@section('heading', 'تعطيل '.$country->name_ar)
@section('content')
<section class="card cn-confirm">
  <div class="card-head"><h2>تأكيد التعطيل</h2></div>
  @if($country->users_count > 0)
    <p class="flash err cn-warn">تنبيه: في <b class="num">{{ $country->users_count }}</b> مستخدم على {{ $country->name_ar }}.</p>
    <p>لو عطّلتها، مش هتظهر في قوايم التسجيل والتقديمات الجديدة هترفضها. المستخدمين الحاليين هيفضلوا على الدولة دي وعملتها.</p>
  @else
    <p>مفيش مستخدمين على {{ $country->name_ar }}. لو عطّلتها مش هتظهر في قوايم التسجيل.</p>
  @endif
  <form method="post" action="{{ route('dashboard.countries.deactivate', $country) }}" class="form-actions">
    @csrf
    <button class="btn gold">{{ $country->users_count > 0 ? 'أيوه، عطّلها رغم كده' : 'تعطيل الدولة' }}</button>
    <a class="btn ghost" href="{{ route('dashboard.countries.index') }}">إلغاء</a>
  </form>
</section>
@endsection

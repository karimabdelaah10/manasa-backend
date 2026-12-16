@extends('dashboard.layout')
@section('title', 'غياب المعلم')
@section('crumb')<a href="{{ route('dashboard.halaqas.index', ['tab' => 'unreported']) }}">الحلقات</a> / غياب المعلم@endsection
@section('heading', 'غياب المعلم')
@section('content')
<form method="post" class="cn-form" action="{{ route('dashboard.halaqas.teacher-absent.store', $halaqa) }}">
  @csrf
  <section class="card">
    <div class="card-head"><h2>{{ $halaqa->council->displayName() }}</h2></div>
    <dl class="kv">
      <dt>المعلم</dt><dd>{{ $halaqa->council->teacher->name }}</dd>
      <dt>الحلقة</dt><dd class="num">{{ \App\Support\Zone::show($halaqa->scheduled_at, $viewer) }}</dd>
      <dt>المدة</dt><dd class="num">{{ $halaqa->duration_minutes }} دقيقة</dd>
    </dl>
    <p class="muted small">الحلقة دي مش هتتحسب للمعلم ولا هتتخصم من الدفعة، وهتتجدول حلقة تعويضية بنفس المدة.</p>
    <label class="field"><span>موعد حلقة التعويض <small class="muted">بتوقيتك ({{ \App\Support\Zone::of($viewer) }})</small></span>
      <input type="datetime-local" name="makeup_at" value="{{ old('makeup_at') }}" required dir="ltr">
      @error('makeup_at')<small class="field-err">{{ $message }}</small>@enderror</label>
  </section>
  <div class="form-actions">
    <button class="btn gold">تسجيل غياب المعلم</button>
    <a class="btn ghost" href="{{ route('dashboard.halaqas.index', ['tab' => 'unreported']) }}">رجوع</a>
  </div>
</form>
@endsection

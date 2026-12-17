@extends('dashboard.layout')
@php
  use App\Support\Zone;
  $teacher = $halaqa->council->teacher;
  $makeup = $halaqa->is_makeup ? $halaqa : $halaqa->makeup;
  $original = $halaqa->is_makeup ? $halaqa->makeupOf : $halaqa;
@endphp
@section('title', 'ميعاد التعويض')
@section('crumb')<a href="{{ route('dashboard.halaqas.show', $halaqa) }}">الحلقة</a> / ميعاد التعويض@endsection
@section('heading', 'غيّر ميعاد التعويض')
@section('content')
<form method="post" class="cn-form" action="{{ route('dashboard.halaqas.makeup.move', $halaqa) }}">
  @csrf
  <section class="card">
    <div class="card-head"><h2>{{ $halaqa->council->displayName() }}</h2></div>
    <dl class="kv">
      <dt>المعلم</dt><dd>{{ $teacher->name }}</dd>
      @if($original)<dt>الحلقة الأصلية</dt><dd class="num">{{ Zone::show($original->scheduled_at, $teacher) }}</dd>@endif
      <dt>ميعاد التعويض الحالي</dt><dd class="num">{{ $makeup ? Zone::show($makeup->scheduled_at, $teacher) : 'مفيش (بعد تاريخ نهاية المجلس)' }}</dd>
      @if($halaqa->council->ends_at)<dt>نهاية المجلس</dt><dd class="num">{{ $halaqa->council->ends_at->toDateString() }}</dd>@endif
    </dl>
    <label class="field"><span>الميعاد الجديد <small class="muted">بتوقيت المعلم ({{ Zone::of($teacher) }})</small></span>
      <input type="datetime-local" name="makeup_at" value="{{ old('makeup_at') }}" required dir="ltr">
      @error('makeup_at')<small class="field-err">{{ $message }}</small>@enderror</label>
    @include('dashboard.halaqas._clash')
    <p class="muted small">لازم يكون في المستقبل وفي أو قبل تاريخ نهاية المجلس. التغيير بيتسجل في السجل.</p>
  </section>
  <div class="form-actions">
    <button class="btn gold">حفظ الميعاد</button>
    <a class="btn ghost" href="{{ route('dashboard.halaqas.show', $halaqa) }}">رجوع</a>
  </div>
</form>
@endsection

@extends('dashboard.layout')
@php
  $type = old('type', 'individual');
  $slots = old('slots', [['day' => 6, 'time' => '18:00', 'duration' => 60]]);
  $checked = array_map('intval', (array) old('student_ids', []));
@endphp
@section('title', 'إنشاء مجلس')
@section('crumb')<a href="{{ route('dashboard.councils.index') }}">المجالس</a> / إنشاء@endsection
@section('heading', 'إنشاء مجلس')
@section('content')
@if($teachers->isEmpty())
  <section class="card"><p class="empty">مفيش معلمين مفعّلين تقدر تعمل ليهم مجالس.</p></section>
@else
<form method="post" class="cn-form" action="{{ route('dashboard.councils.store') }}" data-council-form>
  @csrf
  <section class="card">
    <div class="card-head"><h2>بيانات المجلس</h2></div>
    <div class="cn-grid">
      <label class="field"><span>المعلم</span>
        <select name="teacher_id" required data-teacher-select>
          <option value="">اختار المعلم</option>
          @foreach($teachers as $t)
            <option value="{{ $t->id }}" data-zone="{{ \App\Support\Zone::of($t) }}" @selected((int) old('teacher_id', $preTeacher) === $t->id)>{{ $t->name }}</option>
          @endforeach
        </select>
        @error('teacher_id')<small class="field-err">{{ $message }}</small>@enderror
      </label>
      <label class="field"><span>اسم المجلس <small class="muted">اختياري</small></span>
        <input name="name" value="{{ old('name') }}" maxlength="120" autocomplete="off"></label>
      <div class="field"><span>النوع</span>
        <div class="choices">
          <label class="choice ok"><input type="radio" name="type" value="individual" @checked($type === 'individual') required data-council-type><span>فردي (طالب واحد)</span></label>
          <label class="choice ok"><input type="radio" name="type" value="group" @checked($type === 'group') data-council-type><span>جماعي</span></label>
        </div></div>
      <label class="field"><span>تاريخ البداية</span>
        <input type="date" name="starts_at" value="{{ old('starts_at', \App\Support\Zone::local(now(), auth()->user())->toDateString()) }}" min="{{ \App\Support\Zone::local(now(), auth()->user())->toDateString() }}" required dir="ltr">
        @error('starts_at')<small class="field-err">{{ $message }}</small>@enderror
      </label>
    </div>
  </section>

  <section class="card">
    <div class="card-head"><h2>المواعيد الأسبوعية</h2></div>
    <p class="muted small">الأوقات بتوقيت المعلم <b data-teacher-zone>—</b>. الحلقات بتتخزن UTC وتظهر لكل واحد بتوقيت بلده.</p>
    <div data-slots>
      @foreach($slots as $i => $s)@include('dashboard.councils._slot-row', ['i' => $i, 'v' => $s])@endforeach
    </div>
    <button type="button" class="btn ghost wide add-child" data-slot-add>+ إضافة موعد</button>
    <template data-slot-template>@include('dashboard.councils._slot-row', ['i' => '__i__', 'v' => []])</template>
    @error('slots')<small class="field-err">{{ $message }}</small>@enderror
    @error('slots.*.*')<small class="field-err">{{ $message }}</small>@enderror
  </section>

  <section class="card">
    <div class="card-head"><h2>الطلاب</h2></div>
    <p class="muted small" data-student-hint>اختار طالب واحد للمجلس الفردي، أو أكتر للجماعي.</p>
    @include('dashboard.councils._student-picker', ['students' => $students, 'mode' => 'checkbox', 'name' => 'student_ids[]', 'checked' => $checked])
    @error('student_ids')<small class="field-err">{{ $message }}</small>@enderror
  </section>

  <div class="form-actions">
    <button class="btn gold">إنشاء المجلس</button>
    <a class="btn ghost" href="{{ route('dashboard.councils.index') }}">رجوع</a>
  </div>
</form>
@endif
@endsection

@extends('dashboard.layout')
@php
  use App\Support\Labels as L;
  $for = old('for', 'self');
  $kids = old('children', []);
  $kids = $kids ?: [[]];
  $self = old('self', []);
  $goals = ['حفظ جديد', 'تثبيت المحفوظ', 'تصحيح التلاوة'];
@endphp
@section('title', 'إضافة طالب أو أسرة')
@section('crumb')<a href="{{ route('dashboard.students.index') }}">الطلاب</a> / إضافة@endsection
@section('heading', 'إضافة طالب أو أسرة')
@section('content')
<form method="post" class="cn-form" action="{{ route('dashboard.students.store') }}" data-student-form>
  @csrf
  <section class="card">
    <div class="card-head"><h2>مين هيدرس؟</h2></div>
    <div class="choices">
      @foreach(L::FOR as $k => $label)
        <label class="choice ok"><input type="radio" name="for" value="{{ $k }}" @checked($for === $k) required><span>{{ $label }}</span></label>
      @endforeach
    </div>
  </section>

  <section class="card">
    <div class="card-head"><h2>صاحب الحساب</h2></div>
    <div class="cn-grid">
      <label class="field cn-wide"><span>الاسم</span><input name="owner[name]" value="{{ old('owner.name') }}" required minlength="3" maxlength="120" autocomplete="off"></label>
      <label class="field"><span>الدولة</span>
        <select name="owner[country_id]" required data-country-select>
          <option value="">اختار الدولة</option>
          @foreach($countries as $c)
            <option value="{{ $c->id }}" data-code="{{ $c->phone_code }}" @selected((int) old('owner.country_id') === $c->id)>{{ $c->name_ar }}</option>
          @endforeach
        </select></label>
      <label class="field"><span>رقم الموبايل <small class="muted">كود الدولة: <b dir="ltr" data-phone-code>—</b></small></span>
        <input name="owner[phone]" value="{{ old('owner.phone') }}" required maxlength="20" dir="ltr" inputmode="tel" autocomplete="off"></label>
      <label class="field"><span>واتساب <small class="muted">اختياري</small></span><input name="owner[whatsapp]" value="{{ old('owner.whatsapp') }}" maxlength="20" dir="ltr" inputmode="tel"></label>
      <label class="field"><span>الإيميل <small class="muted">اختياري</small></span><input name="owner[email]" type="email" value="{{ old('owner.email') }}" maxlength="150" dir="ltr"></label>
    </div>
    <p class="muted small">الحساب بيتفعّل فورًا (من غير مراجعة)، وكلمة المرور بتتعمل أوتوماتيك وتظهرلك مرة واحدة بعد الحفظ.</p>
  </section>

  <div data-for-section="self">
    <section class="card">
      <div class="card-head"><h2>هو نفسه كطالب</h2></div>
      <div class="cn-grid">
        <label class="field"><span>السن</span>
          <select name="self[age_range]" required>
            @foreach(L::AGE_RANGE as $k => $label)<option value="{{ $k }}" @selected(($self['age_range'] ?? '') === $k)>{{ $label }}</option>@endforeach
          </select></label>
        <label class="field"><span>النوع</span>
          <select name="self[gender]" required>
            <option value="male" @selected(($self['gender'] ?? '') === 'male')>ذكر</option>
            <option value="female" @selected(($self['gender'] ?? '') === 'female')>أنثى</option>
          </select></label>
        <label class="field"><span>المحفوظ (أجزاء)</span><input name="self[memorized_juz]" type="number" min="0" max="30" value="{{ $self['memorized_juz'] ?? 0 }}" required dir="ltr" inputmode="numeric"></label>
      </div>
      <div class="field"><span>الهدف <small class="muted">اختياري</small></span>
        <div class="chips">
          @foreach($goals as $g)
            <label class="chip"><input type="checkbox" name="self[goals][]" value="{{ $g }}" @checked(in_array($g, $self['goals'] ?? [], true))><span>{{ $g }}</span></label>
          @endforeach
        </div></div>
      @include('dashboard.students._prefs', ['p' => 'self[preferences]', 'v' => $self['preferences'] ?? []])
    </section>
  </div>

  <div data-for-section="child">
    <div data-children>
      @foreach($kids as $i => $kid)
        @include('dashboard.students._child', ['i' => $i, 'v' => $kid])
      @endforeach
    </div>
    <button type="button" class="btn ghost wide add-child" data-child-add>+ إضافة طفل</button>
    <template data-child-template>
      @include('dashboard.students._child', ['i' => '__i__', 'v' => []])
    </template>
  </div>

  <div class="form-actions">
    <button class="btn gold">إنشاء الحسابات</button>
    <a class="btn ghost" href="{{ route('dashboard.students.index') }}">رجوع</a>
  </div>
</form>
@endsection

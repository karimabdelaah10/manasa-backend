@extends('dashboard.layout')
@section('title', 'إضافة معلم')
@section('crumb')<a href="{{ route('dashboard.teachers.index') }}">المعلمون</a> / إضافة معلم@endsection
@section('heading', 'إضافة معلم')
@section('content')
<form method="post" class="cn-form" action="{{ route('dashboard.teachers.store') }}">
  @csrf
  <section class="card">
    <div class="card-head"><h2>بيانات المعلم</h2></div>
    <div class="cn-grid">
      <label class="field cn-wide"><span>الاسم</span><input name="name" value="{{ old('name') }}" required maxlength="120" autocomplete="off"></label>
      <label class="field"><span>النوع</span>
        <select name="gender" required>
          <option value="">اختار</option>
          <option value="male" @selected(old('gender') === 'male')>معلّم (ذكر)</option>
          <option value="female" @selected(old('gender') === 'female')>معلّمة (أنثى)</option>
        </select></label>
      <label class="field"><span>الدولة</span>
        <select name="country_id" required data-country-select>
          <option value="">اختار الدولة</option>
          @foreach($countries as $c)
            <option value="{{ $c->id }}" data-code="{{ $c->phone_code }}" data-currency="{{ $c->currency_symbol }}" @selected((int) old('country_id') === $c->id)>{{ $c->name_ar }}</option>
          @endforeach
        </select></label>
      <label class="field"><span>رقم الموبايل <small class="muted">كود الدولة: <b dir="ltr" data-phone-code>—</b></small></span>
        <input name="phone" value="{{ old('phone') }}" required maxlength="20" dir="ltr" inputmode="tel" autocomplete="off"></label>
      <label class="field"><span>الإيميل <small class="muted">اختياري</small></span><input name="email" type="email" value="{{ old('email') }}" maxlength="150" dir="ltr"></label>
    </div>
  </section>
  <section class="card">
    <div class="card-head"><h2>السعر والمسؤولية</h2></div>
    <div class="cn-grid">
      <label class="field"><span>سعر الساعة <small class="muted">اختياري، بعملة الدولة <b data-currency-symbol></b></small></span>
        <input name="hourly_rate" type="number" step="0.01" min="0" max="99999.99" dir="ltr" inputmode="decimal" value="{{ old('hourly_rate') }}"></label>
      @if(auth()->user()->isSuperAdmin())
        <label class="field"><span>الأدمن المسؤول <small class="muted">اختياري</small></span>
          <select name="responsible_admin_id">
            <option value="">من غير أدمن دلوقتي</option>
            @foreach($admins as $a)
              <option value="{{ $a->id }}" @selected((int) old('responsible_admin_id') === $a->id)>{{ $a->name }}</option>
            @endforeach
          </select></label>
      @else
        <p class="muted small cn-wide">المعلم هيبقى تحت مسؤوليتك تلقائيًا.</p>
      @endif
    </div>
    <p class="muted small">الحساب بيتفعّل فورًا، وكلمة المرور بتتعمل أوتوماتيك وتظهرلك مرة واحدة بعد الحفظ.</p>
  </section>
  <div class="form-actions">
    <button class="btn gold">إنشاء الحساب</button>
    <a class="btn ghost" href="{{ route('dashboard.teachers.index') }}">رجوع</a>
  </div>
</form>
@endsection

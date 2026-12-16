@extends('dashboard.layout')
@section('title', 'إضافة أدمن')
@section('crumb')<a href="{{ route('dashboard.admins.index') }}">الأدمنز</a> / إضافة أدمن@endsection
@section('heading', 'إضافة أدمن')
@section('content')
<form method="post" class="cn-form" action="{{ route('dashboard.admins.store') }}">
  @csrf
  <section class="card">
    <div class="card-head"><h2>بيانات الأدمن</h2></div>
    <div class="cn-grid">
      <label class="field cn-wide"><span>الاسم</span><input name="name" value="{{ old('name') }}" required minlength="3" maxlength="120" autocomplete="off"></label>
      <label class="field"><span>الدولة</span>
        <select name="country_id" required data-country-select>
          <option value="">اختار الدولة</option>
          @foreach($countries as $c)
            <option value="{{ $c->id }}" data-code="{{ $c->phone_code }}" @selected((int) old('country_id') === $c->id)>{{ $c->name_ar }}</option>
          @endforeach
        </select></label>
      <label class="field"><span>رقم الموبايل <small class="muted">كود الدولة: <b dir="ltr" data-phone-code>—</b></small></span>
        <input name="phone" value="{{ old('phone') }}" required maxlength="20" dir="ltr" inputmode="tel" autocomplete="off"></label>
      <label class="field"><span>النوع <small class="muted">اختياري</small></span>
        <select name="gender">
          <option value="">—</option>
          <option value="male" @selected(old('gender') === 'male')>ذكر</option>
          <option value="female" @selected(old('gender') === 'female')>أنثى</option>
        </select></label>
      <label class="field"><span>الإيميل <small class="muted">اختياري</small></span><input name="email" type="email" value="{{ old('email') }}" maxlength="150" dir="ltr"></label>
    </div>
    <p class="muted small">كلمة المرور بتتعمل أوتوماتيك وتظهرلك مرة واحدة بعد الحفظ.</p>
  </section>
  <div class="form-actions">
    <button class="btn gold">إنشاء الأدمن</button>
    <a class="btn ghost" href="{{ route('dashboard.admins.index') }}">رجوع</a>
  </div>
</form>
@endsection

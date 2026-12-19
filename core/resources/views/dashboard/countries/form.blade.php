@extends('dashboard.layout')
@php $isNew = ! $country->exists; @endphp
@section('title', $isNew ? 'إضافة دولة' : 'تعديل '.$country->name_ar)
@section('crumb')<a href="{{ route('dashboard.countries.index') }}">الدول</a> / {{ $isNew ? 'إضافة دولة' : $country->name_ar }}@endsection
@section('heading', $isNew ? 'إضافة دولة' : 'تعديل '.$country->name_ar)
@section('content')
<form method="post" class="cn-form" action="{{ $isNew ? route('dashboard.countries.store') : route('dashboard.countries.update', $country) }}">
  @csrf
  @unless($isNew) @method('PUT') @endunless
  @php $v = fn ($k) => old($k, $country->{$k}); @endphp
  <section class="card">
    <div class="card-head"><h2>الدولة</h2></div>
    <div class="cn-grid">
      <label class="field"><span>الاسم بالعربي</span><input name="name_ar" value="{{ $v('name_ar') }}" required maxlength="80"></label>
      <label class="field"><span>الاسم بالإنجليزي</span><input name="name_en" value="{{ $v('name_en') }}" required maxlength="80" dir="ltr"></label>
      <label class="field"><span>كود الدولة (ISO) <small class="muted">مثال: EG</small></span><input name="iso2" value="{{ $v('iso2') }}" required maxlength="2" dir="ltr" style="text-transform:uppercase"></label>
      <label class="field"><span>كود الموبايل <small class="muted">مثال: +20</small></span><input name="phone_code" value="{{ $v('phone_code') }}" required maxlength="8" dir="ltr" inputmode="tel"></label>
      <label class="field"><span>طول رقم الموبايل <small class="muted">من غير كود الدولة وصفر البداية، مثال مصر: 10. سيبه فاضي لو مش محدد</small></span><input name="phone_length" type="number" min="4" max="15" value="{{ $v('phone_length') }}" dir="ltr" inputmode="numeric"></label>
      <label class="field cn-wide"><span>المنطقة الزمنية <small class="muted">اكتب للبحث، مثال: Africa/Cairo</small></span>
        <input name="timezone" value="{{ $v('timezone') }}" required list="tz-list" dir="ltr" autocomplete="off">
        <datalist id="tz-list">@foreach($timezones as $tz)<option value="{{ $tz }}">@endforeach</datalist></label>
    </div>
  </section>
  <section class="card">
    <div class="card-head"><h2>العملة</h2></div>
    <div class="cn-grid">
      <label class="field"><span>كود العملة <small class="muted">3 حروف كبيرة، مثال: EGP</small></span><input name="currency_code" value="{{ $v('currency_code') }}" required maxlength="3" dir="ltr" style="text-transform:uppercase"></label>
      <label class="field"><span>اسم العملة <small class="muted">مثال: جنيه مصري</small></span><input name="currency_name_ar" value="{{ $v('currency_name_ar') }}" required maxlength="60"></label>
      <label class="field"><span>رمز العملة <small class="muted">مثال: ج.م</small></span><input name="currency_symbol" value="{{ $v('currency_symbol') }}" required maxlength="12"></label>
      <label class="field"><span>الترتيب</span><input name="sort" type="number" min="0" value="{{ $v('sort') }}" dir="ltr"></label>
    </div>
    <label class="check"><input type="checkbox" name="is_active" value="1" @checked(old('_token') ? old('is_active') : $country->is_active)>
      <span>الدولة مفعّلة (بتظهر في قوايم التسجيل)</span></label>
    @unless($isNew)
      @if($country->users_count > 0)
        <p class="muted small">في {{ $country->users_count }} مستخدم على الدولة دي. لو شلت التفعيل هتتوجّه لصفحة تأكيد.</p>
      @endif
    @endunless
  </section>
  <div class="form-actions">
    <button class="btn gold">{{ $isNew ? 'إضافة الدولة' : 'حفظ التعديلات' }}</button>
    <a class="btn ghost" href="{{ route('dashboard.countries.index') }}">رجوع</a>
  </div>
</form>
@endsection

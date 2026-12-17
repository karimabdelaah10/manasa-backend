@extends('dashboard.layout')
@section('title', $teacher->name)
@section('crumb')<a href="{{ route('dashboard.teachers.index') }}">المعلمون</a> / {{ $teacher->name }}@endsection
@section('heading'){{ $teacher->name }}@endsection
@section('keep_heading', '1')
@section('actions')@include('dashboard.partials.status', ['status' => $teacher->status])@endsection
@section('content')
<div class="detail">
  <div class="col">
    <section class="card">
      <div class="card-head"><h2>البيانات</h2></div>
      <dl class="kv">
        <dt>الموبايل</dt><dd dir="ltr" class="num">{{ $teacher->country_code }} {{ $teacher->phone }}</dd>
        @if($teacher->whatsapp)<dt>واتساب</dt><dd dir="ltr" class="num">{{ $teacher->whatsapp }}</dd>@endif
        @if($teacher->email)<dt>الإيميل</dt><dd dir="ltr">{{ $teacher->email }}</dd>@endif
        @if($teacher->gender)<dt>النوع</dt><dd>{{ \App\Support\Labels::GENDER[$teacher->gender] ?? $teacher->gender }}</dd>@endif
        <dt>الدولة</dt><dd>{{ $teacher->country?->name_ar ?? 'لسه متحددتش' }}</dd>
        <dt>سعر الساعة</dt><dd>{{ $teacher->formattedRate() }}</dd>
        <dt>الأدمن المسؤول</dt><dd>{{ $admin?->name ?? 'مفيش' }}</dd>
        <dt>الحساب</dt><dd><a class="link" href="{{ route('dashboard.teacher-accounts.show', $teacher) }}">حساب المعلم (الرصيد والاعتمادات)</a></dd>
        <dt>المجالس</dt><dd class="num"><a class="link" href="{{ route('dashboard.councils.index', ['teacher' => $teacher->id]) }}">{{ $teacher->taught_councils_count }}</a></dd>
      </dl>
    </section>

    @if($canEdit)
      <section class="card">
        <div class="card-head"><h2>الدولة وسعر الساعة</h2></div>
        <form method="post" action="{{ route('dashboard.teachers.update', $teacher) }}" class="cn-form" data-currency-form
          data-stored-country="{{ $teacher->country_id }}" data-stored-rate="{{ $teacher->hourly_rate }}"
          data-old-currency="{{ $teacher->country?->currency_symbol }}">
          @csrf @method('PUT')
          @unless($teacher->country_id)
            <p class="cn-notice" role="alert">لازم تحدد دولة المعلم. سعر الساعة بيتحسب بعملة دولته، ومش هينفع تكتبه قبل ما تحفظ الدولة.</p>
          @endunless
          <div class="cn-grid">
            <div class="field">
              <label for="teacher-country"><span>الدولة</span></label>
              <select id="teacher-country" name="country_id" required data-country-select>
                @unless($teacher->country_id)<option value="">اختار الدولة</option>@endunless
                @foreach($countries as $c)
                  <option value="{{ $c->id }}" data-currency="{{ $c->currency_symbol }}" data-currency-code="{{ $c->currency_code }}" data-country-name="{{ $c->name_ar }}"
                    @selected((int) old('country_id', $teacher->country_id) === $c->id)>{{ $c->name_ar }} ({{ $c->currency_code }})</option>
                @endforeach
              </select>
              @error('country_id')<small class="field-err">{{ $message }}</small>@enderror
            </div>
            <label class="field"><span>سعر الساعة <small class="muted">بعملة الدولة <b data-currency-symbol>{{ $teacher->country?->currency_symbol }}</b></small></span>
              <input name="hourly_rate" type="number" step="0.01" min="0" max="99999.99" dir="ltr" inputmode="decimal"
                value="{{ old('hourly_rate', $teacher->hourly_rate) }}" @disabled(! $teacher->country_id)></label>
          </div>

          {{-- shown by dashboard.js when the country select changes to another country and a rate exists --}}
          <div class="cn-warn-box" data-currency-warning role="alert" hidden>
            <p data-currency-warning-text></p>
            <label class="check"><input type="checkbox" name="confirm_currency_change" value="1" data-currency-confirm disabled @checked(old('confirm_currency_change'))>
              <span>فهمت، السعر مش هيتحوّل</span></label>
          </div>
          @error('confirm_currency_change')<p class="field-err" role="alert">{{ $message }}</p>@enderror

          @if($teacher->country_id)
            <p class="muted small">لو غيّرت الدولة، السعر هيفضل بنفس الرقم بعملة الدولة الجديدة من غير تحويل.</p>
          @endif
          <div class="form-actions"><button class="btn gold">حفظ</button></div>
        </form>
      </section>
    @endif
  </div>

  <aside class="col narrow">
    <section class="card sticky">
      <div class="card-head"><h2>إجراءات الحساب</h2></div>
      @include('dashboard.partials.account-actions', ['account' => $teacher, 'canStatus' => $canStatus, 'canReset' => $canReset])
      @unless($canStatus || $canReset)<p class="muted small">مفيش إجراءات متاحة ليك على الحساب ده.</p>@endunless
    </section>
  </aside>
</div>
@endsection

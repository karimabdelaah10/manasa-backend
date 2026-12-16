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
        <dt>المجالس</dt><dd class="num">{{ $teacher->taught_councils_count }} <small class="muted">(صفحة المجالس قريبًا)</small></dd>
      </dl>
    </section>

    @if($canEdit)
      <section class="card">
        <div class="card-head"><h2>الدولة وسعر الساعة</h2></div>
        <form method="post" action="{{ route('dashboard.teachers.update', $teacher) }}" class="cn-form">
          @csrf @method('PUT')
          <div class="cn-grid">
            <label class="field"><span>الدولة</span>
              <select name="country_id" required>
                @unless($teacher->country_id)<option value="">اختار الدولة</option>@endunless
                @foreach($countries as $c)
                  <option value="{{ $c->id }}" @selected((int) old('country_id', $teacher->country_id) === $c->id)>{{ $c->name_ar }} ({{ $c->currency_code }})</option>
                @endforeach
              </select></label>
            <label class="field"><span>سعر الساعة <small class="muted">بعملة الدولة {{ $teacher->country ? '('.$teacher->country->currency_symbol.')' : '' }}</small></span>
              <input name="hourly_rate" type="number" step="0.01" min="0" max="99999.99" dir="ltr" inputmode="decimal"
                value="{{ old('hourly_rate', $teacher->hourly_rate) }}"></label>
          </div>
          @unless($teacher->country_id)
            <p class="muted small">اختار الدولة الأول، وبعدين اكتب السعر (بيتحسب بعملة الدولة).</p>
          @else
            <p class="muted small">لو غيّرت الدولة، السعر هيتحسب بعملة الدولة الجديدة من غير تحويل.</p>
          @endunless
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

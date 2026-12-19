@extends('dashboard.layout')
@php use App\Support\Labels as L; @endphp
@section('title', $owner->name)
@section('crumb')<a href="{{ route('dashboard.students.index') }}">الطلاب</a> / {{ $owner->name }}@endsection
@section('heading'){{ $owner->name }}@endsection
@section('keep_heading', '1')
@section('actions')@include('dashboard.partials.status', ['status' => $owner->status])@endsection
@section('content')
<div class="detail">
  <div class="col">
    <section class="card">
      <div class="card-head"><h2>صاحب الحساب</h2></div>
      @unless($owner->country_id)<div class="cn-warn-box" role="alert">لازم تحدد دولة صاحب الحساب</div>@endunless
      <dl class="kv">
        <dt>الموبايل</dt><dd dir="ltr" class="num">{{ $owner->country_code }} {{ $owner->phone }}</dd>
        @if($owner->whatsapp)<dt>واتساب</dt><dd dir="ltr" class="num">{{ $owner->whatsapp }}</dd>@endif
        @if($owner->email)<dt>الإيميل</dt><dd dir="ltr">{{ $owner->email }}</dd>@endif
        <dt>الدولة</dt><dd>{{ $owner->country?->name_ar ?? '—' }}</dd>
        @if($owner->gender)<dt>النوع</dt><dd>{{ L::GENDER[$owner->gender] ?? $owner->gender }}</dd>@endif
        <dt>الدور</dt><dd>{{ $owner->roles->pluck('name')->contains('student') ? 'طالب' : '' }}{{ $owner->roles->pluck('name')->contains('student') && $owner->roles->pluck('name')->contains('guardian') ? ' + ' : '' }}{{ $owner->roles->pluck('name')->contains('guardian') ? 'ولي أمر' : '' }}</dd>
        <dt>اتعمل بواسطة</dt><dd>{{ $owner->creator?->name ?? 'تقديم من الموقع' }}</dd>
      </dl>
    </section>

    <section class="card">
      <div class="card-head"><h2>الأطفال</h2></div>
      @forelse($children as $kid)
        <div class="row-link">
          <span class="grow"><b>{{ $kid->name }}</b><small>{{ $kid->gender === 'male' ? 'ولد' : ($kid->gender === 'female' ? 'بنت' : '') }}{{ $kid->birth_date ? ' · '.$kid->birth_date->age.' سنة' : '' }}</small></span>
          <span class="tag">رقم الطالب <b class="num">{{ $kid->student_number }}</b></span>
          @include('dashboard.partials.status', ['status' => $kid->status])
          @can('changeStatus', $kid)
            @if($kid->status->value === 'active')
              <form method="post" action="{{ route('dashboard.accounts.suspend', $kid) }}" onsubmit="return confirm('توقيف حساب {{ $kid->name }}؟')">@csrf<button class="btn ghost danger sm">توقيف</button></form>
            @elseif($kid->status->value === 'suspended')
              <form method="post" action="{{ route('dashboard.accounts.reactivate', $kid) }}">@csrf<button class="btn gold sm">تفعيل</button></form>
            @endif
          @endcan
        </div>
      @empty
        <p class="empty">مفيش أطفال مسجّلين على الحساب ده.</p>
      @endforelse
    </section>

    <section class="card">
      <div class="card-head"><h2>ربط ولي الأمر</h2></div>
      @forelse($children as $kid)
        <div class="row-link"><span class="grow"><b>{{ $owner->name }}</b><small>ولي أمر {{ $kid->name }}</small></span></div>
      @empty
        <p class="empty">مفيش روابط ولي أمر على الحساب ده.</p>
      @endforelse
    </section>

    <section class="card">
      <div class="card-head"><h2>المجالس</h2></div>
      <p class="empty">المجالس هتظهر هنا لما صفحة المجالس تتعمل.</p>
    </section>
  </div>

  <aside class="col narrow">
    <section class="card sticky">
      <div class="card-head"><h2>إجراءات الحساب</h2></div>
      @include('dashboard.partials.account-actions', ['account' => $owner, 'canStatus' => $canStatus, 'canReset' => $canReset])
      @unless($canStatus || $canReset)<p class="muted small">مفيش إجراءات متاحة ليك على الحساب ده.</p>@endunless
      @if($owner->children()->exists())<p class="muted small">إعادة التعيين بتغيّر كلمة المرور للأسرة كلها (صاحب الحساب والأطفال بيشاركوا نفس الكلمة).</p>@endif
    </section>
  </aside>
</div>
@endsection

@extends('dashboard.layout')
@section('title', 'الأدمنز')
@section('heading', 'الأدمنز')
@section('content')
<p class="muted small cn-note">كل أدمن مسؤول عن معلمين، وبيشوف معلميه وطلاب مجالسهم بس. الصفحة دي للسوبر أدمن.</p>
<div class="filters">
  <a class="btn gold desk-only" href="{{ route('dashboard.admins.create') }}">إضافة أدمن جديد</a>
</div>

<section class="card flush">
  <table class="table t-people">
    <thead><tr><th>الأدمن</th><th>الموبايل</th><th>الدولة</th><th>المعلمين</th><th>الحالة</th></tr></thead>
    <tbody>
    @forelse($admins as $a)
      <tr onclick="location.href='{{ route('dashboard.admins.show', $a) }}'">
        <td class="c-main"><a href="{{ route('dashboard.admins.show', $a) }}"><b>{{ $a->name }}</b></a></td>
        <td class="c-sub num" dir="ltr">{{ $a->country_code }} {{ $a->phone }}</td>
        <td class="c-hide">{{ $a->country?->name_ar ?? '—' }}</td>
        <td class="c-end2 num">{{ $a->teachers_count }} <small class="muted">معلم</small></td>
        <td class="c-end">@include('dashboard.partials.status', ['status' => $a->status])</td>
      </tr>
    @empty
      <tr><td colspan="5" class="empty">مفيش أدمنز لسه.</td></tr>
    @endforelse
    </tbody>
  </table>
</section>

<section class="card">
  <div class="card-head"><h2>تحويل مستخدم موجود لأدمن</h2></div>
  <form method="post" action="{{ route('dashboard.admins.promote') }}" class="inline-form">
    @csrf
    <div class="field"><label for="promote-phone">رقم موبايل المستخدم <small class="muted">لازم يكون حساب مفعّل</small></label>
      @include('dashboard.partials.phone-input', ['id' => 'promote-phone', 'countries' => $countries])
    </div>
    <button class="btn gold">تحويل لأدمن</button>
  </form>
</section>
<a class="btn gold decide-fab" href="{{ route('dashboard.admins.create') }}">إضافة أدمن جديد</a>
@endsection

@extends('dashboard.layout')
@section('title', 'المعلمون')
@section('heading', 'المعلمون')
@section('content')
@php
  $tabs = ['all' => 'الكل', 'active' => 'مفعّل', 'suspended' => 'موقوف', 'pending' => 'قيد المراجعة'];
@endphp
<form class="filters" method="get">
  <div class="seg" role="tablist">
    @foreach($tabs as $k => $label)
      <a href="{{ request()->fullUrlWithQuery(['status' => $k, 'page' => null]) }}" @class(['on' => $status === $k])>{{ $label }}</a>
    @endforeach
  </div>
  <label class="search">
    <svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="6.5"/><path d="M20 20l-4.2-4.2"/></svg>
    <input name="q" value="{{ $q }}" placeholder="اسم أو موبايل">
    <input type="hidden" name="status" value="{{ $status }}">
  </label>
  <a class="btn gold desk-only" href="{{ route('dashboard.teachers.create') }}">إضافة معلم</a>
</form>

<section class="card flush">
  <table class="table t-people">
    <thead><tr><th>المعلم</th><th>الموبايل</th><th>الدولة</th><th>سعر الساعة</th><th>الأدمن المسؤول</th><th>المجالس</th><th>الحالة</th></tr></thead>
    <tbody>
    @forelse($teachers as $t)
      <tr onclick="location.href='{{ route('dashboard.teachers.show', $t) }}'">
        <td class="c-main"><a href="{{ route('dashboard.teachers.show', $t) }}"><b>{{ $t->name }}</b></a></td>
        <td class="c-sub num" dir="ltr">{{ $t->country_code }} {{ $t->phone }}</td>
        <td class="c-hide">{{ $t->country?->name_ar ?? '—' }}</td>
        <td class="c-end2 num">{{ $t->formattedRate() }}</td>
        <td class="c-hide">{{ $t->currentAssignment?->admin?->name ?? '—' }}</td>
        <td class="c-hide num">{{ $t->taught_councils_count }}</td>
        <td class="c-end">@include('dashboard.partials.status', ['status' => $t->status])</td>
      </tr>
    @empty
      <tr><td colspan="7" class="empty">مفيش معلمين بالشكل ده.</td></tr>
    @endforelse
    </tbody>
  </table>
</section>
@include('dashboard.partials.pager', ['paginator' => $teachers])
<a class="btn gold decide-fab" href="{{ route('dashboard.teachers.create') }}">إضافة معلم</a>
@endsection

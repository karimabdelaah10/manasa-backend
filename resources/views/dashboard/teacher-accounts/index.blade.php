@extends('dashboard.layout')
@php use App\Support\TeacherAccount; use App\Support\Zone; @endphp
@section('title', 'حسابات المعلمين')
@section('heading', 'حسابات المعلمين')
@section('content')
<form class="filters" method="get">
  <div class="seg" role="tablist">
    @foreach($filters as $k => $label)
      <a href="{{ request()->fullUrlWithQuery(['status' => $k, 'page' => null]) }}" @class(['on' => $filter === $k])>{{ $label }}</a>
    @endforeach
  </div>
  <label class="search">
    <svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="6.5"/><path d="M20 20l-4.2-4.2"/></svg>
    <input name="q" value="{{ $q }}" placeholder="اسم أو موبايل">
    <input type="hidden" name="status" value="{{ $filter }}">
  </label>
</form>

<section class="card flush">
  <table class="table t-people">
    <thead><tr><th>المعلم</th><th>الدولة</th><th>العملة</th><th>الرصيد الجاري</th><th>ساعات الجاري</th><th>آخر اعتماد</th><th>مستحق للصرف</th></tr></thead>
    <tbody>
    @forelse($teachers as $t)
      @php $mixed = (int) $t->current_currencies > 1; $cur = $mixed ? null : ($t->current_currency ?? $t->country?->currency_code); @endphp
      <tr onclick="location.href='{{ route('dashboard.teacher-accounts.show', $t) }}'">
        <td class="c-main"><a href="{{ route('dashboard.teacher-accounts.show', $t) }}"><b>{{ $t->name }}</b></a></td>
        <td class="c-hide">{{ $t->country?->name_ar ?? '—' }}</td>
        <td class="c-hide num">{{ $t->country?->currency_code ?? '—' }}</td>
        <td class="c-sub num @if((float) $t->current_balance < 0) money-neg @endif">{{ $mixed ? 'أكتر من عملة' : TeacherAccount::money($t->current_balance, $cur) }}</td>
        <td class="c-hide num">{{ round((float) $t->current_minutes / 60, 2) }} ساعة</td>
        <td class="c-hide num">{{ $t->last_settled_at ? Zone::show($t->last_settled_at, $viewer) : '—' }}</td>
        <td class="c-end num">{{ (float) $t->due_amount > 0 ? TeacherAccount::money($t->due_amount, $t->due_currency) : '—' }}</td>
      </tr>
    @empty
      <tr><td colspan="7" class="empty">مفيش معلمين بالشكل ده.</td></tr>
    @endforelse
    </tbody>
  </table>
</section>
@include('dashboard.partials.pager', ['paginator' => $teachers])
@endsection

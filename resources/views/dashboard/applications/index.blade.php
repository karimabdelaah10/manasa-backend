@extends('dashboard.layout')
@section('title', 'طلبات الالتحاق')
@section('heading', 'طلبات الالتحاق')
@section('content')
@php
  $tabs = ['open' => 'محتاجة مراجعة', 'approved' => 'مقبولة', 'rejected' => 'مرفوضة', 'all' => 'الكل'];
  $types = ['' => 'الكل', 'student' => 'طلاب', 'teacher' => 'معلمين'];
@endphp
<form class="filters" method="get">
  <div class="seg" role="tablist">
    @foreach($tabs as $k => $label)
      <a href="{{ request()->fullUrlWithQuery(['status' => $k, 'page' => null]) }}" @class(['on' => $status === $k])>{{ $label }}</a>
    @endforeach
  </div>
  <div class="seg small">
    @foreach($types as $k => $label)
      <a href="{{ request()->fullUrlWithQuery(['type' => $k ?: null, 'page' => null]) }}" @class(['on' => ($type?->value ?? '') === $k])>{{ $label }}</a>
    @endforeach
  </div>
  <label class="search">
    <svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="6.5"/><path d="M20 20l-4.2-4.2"/></svg>
    <input name="q" value="{{ $q }}" placeholder="اسم، موبايل، أو رقم الطلب">
    <input type="hidden" name="status" value="{{ $status }}">
    @if($type)<input type="hidden" name="type" value="{{ $type->value }}">@endif
  </label>
</form>

<section class="card flush">
  <table class="table">
    <thead><tr><th>رقم الطلب</th><th>الاسم</th><th>النوع</th><th>الموبايل</th><th>اتقدّم</th><th>الحالة</th></tr></thead>
    <tbody>
    @forelse($requests as $r)
      <tr onclick="location.href='{{ route('dashboard.applications.show', $r) }}'">
        <td><a class="ref" href="{{ route('dashboard.applications.show', $r) }}">{{ $r->reference }}</a></td>
        <td><b>{{ $r->user->name }}</b>
          @if($r->type->value === 'student' && count($r->payload['children'] ?? []))
            <small class="muted"> + {{ count($r->payload['children']) }} {{ count($r->payload['children']) > 2 ? 'أطفال' : (count($r->payload['children']) == 2 ? 'طفلين' : 'طفل') }}</small>
          @endif</td>
        <td>{{ $r->type->label() }}</td>
        <td dir="ltr" class="num">{{ $r->user->phone }}</td>
        <td class="muted">{{ $r->created_at->diffForHumans() }}</td>
        <td>@include('dashboard.partials.status', ['status' => $r->status])</td>
      </tr>
    @empty
      <tr><td colspan="6" class="empty">مفيش طلبات هنا.</td></tr>
    @endforelse
    </tbody>
  </table>
</section>
{{ $requests->links('dashboard.partials.pager') }}
@endsection

@extends('dashboard.layout')
@section('title', 'الدول')
@section('heading', 'الدول')
@section('actions')<a class="btn gold" href="{{ route('dashboard.countries.create') }}">إضافة دولة</a>@endsection
@section('content')
<p class="muted small cn-note">كل معلم بيتحاسب بعملة دولته. التعديل هنا للسوبر أدمن بس.</p>
<section class="card flush">
  <table class="table t-countries">
    <thead><tr><th>الدولة</th><th>كود الموبايل</th><th>العملة</th><th>المنطقة الزمنية</th><th>المستخدمين</th><th>الحالة</th></tr></thead>
    <tbody>
    @forelse($countries as $c)
      <tr onclick="if(!event.target.closest('a,button,form'))location.href='{{ route('dashboard.countries.edit', $c) }}'">
        <td><a href="{{ route('dashboard.countries.edit', $c) }}"><b>{{ $c->name_ar }}</b></a> <small class="muted" dir="ltr">{{ $c->name_en }} · {{ $c->iso2 }}</small></td>
        <td dir="ltr" class="num">{{ $c->phone_code }}</td>
        <td>{{ $c->currency_name_ar }} <small class="muted" dir="ltr">{{ $c->currency_code }} · {{ $c->currency_symbol }}</small></td>
        <td dir="ltr" class="muted">{{ $c->timezone }}</td>
        <td class="num">{{ $c->users_count }} <small class="muted cn-users-label">مستخدم</small></td>
        <td>
          @if($c->is_active)
            <a class="pill st-approved cn-toggle" href="{{ route('dashboard.countries.deactivate', $c) }}" title="تعطيل">مفعّلة</a>
          @else
            <form method="post" action="{{ route('dashboard.countries.activate', $c) }}" class="cn-inline">@csrf
              <button class="pill st-rejected cn-toggle" title="تفعيل">معطّلة · تفعيل</button>
            </form>
          @endif
        </td>
      </tr>
    @empty
      <tr><td colspan="6" class="empty">مفيش دول لسه.</td></tr>
    @endforelse
    </tbody>
  </table>
</section>
@endsection

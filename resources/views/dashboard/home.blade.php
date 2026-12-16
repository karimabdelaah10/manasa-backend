@extends('dashboard.layout')
@section('heading', 'أهلاً، '.explode(' ', auth()->user()->name)[0])
@section('content')
<section class="stats">
  <a class="stat accent" href="{{ route('dashboard.applications.index', ['type' => 'student']) }}">
    <small>طلبات طلاب مستنية</small><b>{{ $stats['pending_students'] }}</b></a>
  <a class="stat accent" href="{{ route('dashboard.applications.index', ['type' => 'teacher']) }}">
    <small>طلبات معلمين مستنية</small><b>{{ $stats['pending_teachers'] }}</b></a>
  <div class="stat"><small>طلاب مفعّلين</small><b>{{ $stats['students'] }}</b></div>
  <div class="stat"><small>معلمين مفعّلين</small><b>{{ $stats['teachers'] }}</b></div>
</section>

<section class="card">
  <div class="card-head"><h2>أحدث الطلبات اللي محتاجة مراجعة</h2>
    <a class="link" href="{{ route('dashboard.applications.index') }}">كل الطلبات</a></div>
  @forelse($latest as $r)
    <a class="row-link" href="{{ route('dashboard.applications.show', $r) }}">
      <span class="ref">{{ $r->reference }}</span>
      <span class="grow"><b>{{ $r->user->name }}</b><small>{{ $r->type->label() }} · {{ $r->created_at->diffForHumans() }}</small></span>
      @include('dashboard.partials.status', ['status' => $r->status])
    </a>
  @empty
    <p class="empty">مفيش طلبات مستنية. كله متراجع.</p>
  @endforelse
</section>
@endsection

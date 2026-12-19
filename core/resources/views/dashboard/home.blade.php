@extends('dashboard.layout')
@section('heading', 'أهلاً، '.explode(' ', auth()->user()->name)[0])
@section('content')
<section class="stats">
  <a class="stat accent has-symbols" href="{{ route('dashboard.applications.index', ['type' => 'student']) }}">
    <span class="symbols-layer" data-symbols="stat" data-density=".35"></span><small>طلبات طلاب مستنية</small><b data-count="{{ $stats['pending_students'] }}">{{ $stats['pending_students'] }}</b></a>
  <a class="stat accent has-symbols" href="{{ route('dashboard.applications.index', ['type' => 'teacher']) }}">
    <span class="symbols-layer" data-symbols="stat" data-density=".35"></span><small>طلبات معلمين مستنية</small><b data-count="{{ $stats['pending_teachers'] }}">{{ $stats['pending_teachers'] }}</b></a>
  <a class="stat" href="{{ route('dashboard.students.index') }}"><small>طلاب مفعّلين</small><b data-count="{{ $stats['students'] }}">{{ $stats['students'] }}</b></a>
  <a class="stat" href="{{ route('dashboard.teachers.index', ['status' => 'active']) }}"><small>معلمين مفعّلين</small><b data-count="{{ $stats['teachers'] }}">{{ $stats['teachers'] }}</b></a>
</section>

@if($alerts->isNotEmpty())
<section class="card attn" id="attention">
  <div class="card-head"><h2>محتاج انتباهك <span class="tag"><b>{{ $alertTotal }}</b></span></h2>
    <a class="link" href="{{ route('dashboard.halaqas.index') }}">الحلقات</a></div>
  @foreach($alerts as $al)
    @php
      $href = match ($al->type) {
        \App\Models\Alert::UNREPORTED => route('dashboard.halaqas.index', ['tab' => 'unreported']),
        \App\Models\Alert::RENEWAL => route('dashboard.councils.show', $al->council_id).'#batches',
        \App\Models\Alert::MAKEUP_BLOCKED => route('dashboard.councils.show', $al->council_id),
        default => route('dashboard.halaqas.index', ['tab' => 'requests']),
      };
    @endphp
    <div class="attn-row">
      <a class="grow" href="{{ $href }}"><b>{{ $al->subject }}</b><small>{{ $al->created_at->diffForHumans() }}</small></a>
      <form method="post" action="{{ route('dashboard.alerts.read', $al) }}">@csrf<button class="btn ghost sm">تمام</button></form>
    </div>
  @endforeach
</section>
@endif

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

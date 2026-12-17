@extends('dashboard.layout')
@php
  use App\Support\Zone;
  use App\Enums\HalaqaStatus;
  $notHeld = $halaqa->status === HalaqaStatus::NotHeld;
  $makeup = $halaqa->makeup;
@endphp
@section('title', 'تفاصيل الحلقة')
@section('crumb')<a href="{{ route('dashboard.councils.show', $halaqa->council_id) }}">{{ $halaqa->council->displayName() }}</a> / حلقة@endsection
@section('heading', 'تفاصيل الحلقة')
@section('content')
<section class="card">
  <div class="card-head"><h2>{{ $halaqa->council->displayName() }}</h2> @include('dashboard.partials.status', ['status' => $halaqa->status])</div>
  <dl class="kv">
    <dt>المعلم</dt><dd>{{ $halaqa->council->teacher->name }}</dd>
    <dt>الموعد</dt><dd class="num">{{ Zone::show($halaqa->scheduled_at, $viewer) }} <small class="muted" dir="ltr">({{ Zone::of($viewer) }})</small></dd>
    <dt>المدة</dt><dd class="num">{{ $halaqa->duration_minutes }} دقيقة</dd>
    @if($halaqa->batch_id)<dt>الدفعة</dt><dd class="num">#{{ $halaqa->batch_id }}</dd>@endif
    @if($halaqa->is_makeup && $halaqa->makeupOf)
      <dt>تعويض عن</dt><dd><a class="num" href="{{ route('dashboard.halaqas.show', $halaqa->makeupOf) }}">{{ Zone::show($halaqa->makeupOf->scheduled_at, $viewer) }}</a></dd>
    @endif
    @if($notHeld)
      <dt>سبب إن الحلقة ماتعملتش</dt><dd>{{ $halaqa->not_held_reason?->label() ?? 'مش متحدد' }}</dd>
      <dt>حلقة التعويض</dt>
      <dd>
        @if($makeup)<a class="num" href="{{ route('dashboard.halaqas.show', $makeup) }}">{{ Zone::show($makeup->scheduled_at, $viewer) }}</a> · {{ $makeup->status->label() }}
        @elseif($halaqa->not_held_reason?->givesMakeup())<span class="muted">ماتعملتش (بعد تاريخ نهاية المجلس، والأدمن المسؤول اتنبّه)</span>
        @else<span class="muted">مفيش</span>@endif
      </dd>
    @endif
    <dt>الاعتماد</dt><dd>{{ $halaqa->isFullyApproved() ? ($halaqa->auto_approved ? 'اتعتمدت أوتوماتيك' : 'معتمدة') : ($halaqa->isApproved() ? 'معتمدة لبعض الطلاب' : 'لسه') }}</dd>
  </dl>
</section>

@if(\App\Http\Controllers\Dashboard\HalaqaController::canMoveMakeup($halaqa))
  <section class="card">
    <div class="card-head"><h2>حلقة التعويض</h2></div>
    <p class="muted small">{{ $notHeld && ! $makeup ? 'مفيش حلقة تعويض لإن مكانها كان هيبقى بعد نهاية المجلس. تقدر تحدد ميعاد بنفسك لحد تاريخ النهاية.' : 'تقدر تنقل حلقة التعويض لميعاد تاني طول ما هي لسه متجدولة وماتسجلتش.' }}</p>
    <div class="form-actions"><a class="btn gold" href="{{ route('dashboard.halaqas.makeup', $halaqa->is_makeup || ! $makeup ? $halaqa : $makeup) }}">غيّر ميعاد التعويض</a></div>
  </section>
@endif

@if($notHeld)
  <section class="card">
    <div class="card-head"><h2>تغيير السبب</h2></div>
    <form method="post" class="cn-form" action="{{ route('dashboard.halaqas.reason', $halaqa) }}">
      @csrf
      <label class="field"><span>السبب</span>
        <select name="not_held_reason" required>
          @foreach(\App\Enums\NotHeldReason::cases() as $r)<option value="{{ $r->value }}" @selected($halaqa->not_held_reason === $r)>{{ $r->label() }}</option>@endforeach
        </select>
        @error('not_held_reason')<small class="field-err">{{ $message }}</small>@enderror</label>
      <p class="muted small">تغيير السبب إلى المعلم أو الأكاديمية بيعمل حلقة تعويض، وتغييره للطالب بيلغي حلقة التعويض لو لسه ماتعملتش. لو حلقة التعويض اتعملت بالفعل التغيير بيترفض. التغيير بيتسجل في السجل.</p>
      <div class="form-actions"><button class="btn gold">حفظ السبب</button></div>
    </form>
  </section>
@endif

@if($halaqa->attendances->isNotEmpty())
  <section class="card flush">
    <div class="card-head pad"><h2>الطلاب</h2></div>
    @foreach($halaqa->attendances as $a)
      <div class="h-row"><div class="grow"><b>{{ $a->student->name }}</b>
        <small><span class="pill st-{{ $a->status->value }}">{{ $a->status->label() }}</span>
          @if(! $a->approved_at && $halaqa->isApproved())<span class="pill st-postponed">مستني الاعتماد</span>@endif</small></div></div>
    @endforeach
  </section>
@endif

<section class="card flush">
  <div class="card-head pad"><h2>السجل</h2></div>
  @forelse($logs as $log)
    <div class="h-row"><div class="grow"><b>{{ $log->action }}</b>
      <small>{{ $log->actor?->name ?? 'النظام' }} · <span class="num">{{ Zone::show($log->created_at, $viewer) }}</span></small>
      <small dir="ltr" class="muted">{{ json_encode($log->before, JSON_UNESCAPED_UNICODE) }} → {{ json_encode($log->after, JSON_UNESCAPED_UNICODE) }}</small></div></div>
  @empty
    <p class="empty">مفيش سجل.</p>
  @endforelse
</section>
@endsection

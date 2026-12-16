@extends('dashboard.layout')
@section('title', 'الحلقات')
@section('heading', 'الحلقات')
@section('content')
@php use App\Support\Zone; @endphp
<div class="filters">
  <div class="seg" role="tablist">
    @foreach($tabs as $k => $label)
      <a href="{{ route('dashboard.halaqas.index', ['tab' => $k]) }}" @class(['on' => $tab === $k])>{{ $label }} <em class="seg-n num">{{ $counts[$k] }}</em></a>
    @endforeach
  </div>
</div>
<p class="muted small zone-note">المواعيد بتوقيتك: <b dir="ltr">{{ Zone::of($viewer) }}</b></p>

@if($tab === 'review')
  <form method="post" id="bulk" action="{{ route('dashboard.halaqas.approve-many') }}">@csrf</form>
  <section class="card flush">
    <div class="card-head pad"><h2>تقارير مستنية الاعتماد</h2>
      <button class="btn gold sm desk-only" form="bulk">اعتماد المحدد</button></div>
    <p class="muted small pad">التقرير بيتعتمد لوحده بعد ٤٨ ساعة من تقديمه. الطالب اللي عنده طلب تأجيل مستني قرار بيستنى لوحده، وباقي الطلاب بيتعتمدوا عادي.</p>
    @forelse($items as $h)
      @php $why = $approver->problem($h->loadMissing('council.teacher')); @endphp
      <div class="h-row">
        <label class="h-check"><input type="checkbox" name="ids[]" value="{{ $h->id }}" form="bulk" @disabled($why)><span class="sr">اختيار</span></label>
        <div class="grow">
          <b>{{ $h->council->displayName() }}</b>
          <small>{{ $h->council->teacher->name }} · <span class="num">{{ Zone::show($h->scheduled_at, $viewer) }}</span> · <span class="num">{{ $h->duration_minutes }}</span> دقيقة</small>
          <small>
            @include('dashboard.partials.status', ['status' => $h->status])
            @foreach($h->attendances as $a)<span class="pill st-{{ $a->status->value }}">{{ $a->status->label() }}</span>@endforeach
            @if($h->not_held_reason)<span class="tag">{{ $h->not_held_reason->label() }}</span>@endif
            @if($h->reported_by !== $h->council->teacher_id)<span class="tag">سجّلها الأدمن</span>@endif
            @if($h->approved_at)<span class="tag">معتمدة لبعض الطلاب</span>@endif
            @if($h->pending_count)<span class="pill st-postponed">طلب تأجيل مستني</span>@endif
          </small>
          @if($why)<small class="h-why">{{ $why }}</small>@endif
        </div>
        <div class="h-actions">
          <a class="btn ghost sm" href="{{ route('dashboard.halaqas.show', $h) }}">التفاصيل</a>
          @unless($h->isApproved())<a class="btn ghost sm" href="{{ route('dashboard.halaqas.record', $h) }}">عرض / تعديل</a>@endunless
          <button class="btn gold sm" form="bulk" formaction="{{ route('dashboard.halaqas.approve', $h) }}" @disabled($why)>اعتماد</button>
        </div>
      </div>
    @empty
      <p class="empty">مفيش تقارير مستنية اعتماد.</p>
    @endforelse
  </section>
  @if($items->total() > 0)<button class="btn gold decide-fab" form="bulk">اعتماد المحدد</button>@endif

@elseif($tab === 'unreported')
  <section class="card flush">
    <div class="card-head pad"><h2>حلقات عدّى معادها ومحدش قدّم تقريرها</h2></div>
    <p class="muted small pad">الحلقات دي مابتتعتمدش لوحدها. سجّلها بنفسك أو سجّل غياب المعلم.</p>
    @forelse($items as $h)
      <div class="h-row">
        <div class="grow">
          <b>{{ $h->council->displayName() }}</b>
          <small>{{ $h->council->teacher->name }} · <span class="num">{{ Zone::show($h->scheduled_at, $viewer) }}</span> · <span class="num">{{ $h->duration_minutes }}</span> دقيقة</small>
        </div>
        <div class="h-actions">
          <a class="btn gold sm" href="{{ route('dashboard.halaqas.record', $h) }}">سجّل الحلقة</a>
          <a class="btn ghost danger sm" href="{{ route('dashboard.halaqas.teacher-absent', $h) }}">المعلم غايب</a>
        </div>
      </div>
    @empty
      <p class="empty">مفيش حلقات من غير تقرير.</p>
    @endforelse
  </section>

@else
  <section class="card flush">
    <div class="card-head pad"><h2>طلبات التأجيل المستنية</h2></div>
    @forelse($items as $r)
      @php $individual = $r->halaqa->council->type === \App\Enums\CouncilType::Individual; @endphp
      <div class="h-row h-req">
        <div class="grow">
          <b>{{ $r->student->name }} <small class="muted">· {{ $r->halaqa->council->displayName() }}</small></b>
          <small>{{ $r->halaqa->council->teacher->name }} · حلقة <span class="num">{{ Zone::show($r->halaqa->scheduled_at, $viewer) }}</span>
            @if($r->halaqa->scheduled_at->isPast())<span class="pill st-absent">الحلقة بدأت</span>@endif
            @if($r->escalated_at)<span class="pill st-postponed">اتصعّد للأدمن</span>@endif</small>
          <small class="h-reason">«{{ $r->reason }}»</small>
        </div>
        <form method="post" action="{{ route('dashboard.postponements.decide', $r) }}" class="h-decide">
          @csrf
          @if($individual)
            <label class="field"><span>الموعد الجديد <small class="muted">لو هتقبل</small></span>
              <input type="datetime-local" name="new_scheduled_at" dir="ltr"></label>
          @else
            <p class="muted small">مجلس جماعي: لو اتقبل الطالب بيتسجل «معتذر» من غير تعويض.</p>
          @endif
          <div class="h-actions">
            <button class="btn gold sm" name="decision" value="accept">قبول</button>
            <button class="btn ghost danger sm" name="decision" value="reject">رفض</button>
          </div>
        </form>
      </div>
    @empty
      <p class="empty">مفيش طلبات تأجيل مستنية.</p>
    @endforelse
  </section>
@endif
@include('dashboard.partials.pager', ['paginator' => $items])
@endsection

@extends('dashboard.layout')
@section('title', $council->displayName())
@section('crumb')<a href="{{ route('dashboard.councils.index') }}">المجالس</a> / {{ $council->displayName() }}@endsection
@section('heading'){{ $council->displayName() }}@endsection
@section('keep_heading', '1')
@section('actions')@include('dashboard.partials.status', ['status' => $council->status])@endsection
@section('content')
@php
  use App\Support\Zone;
  $slots = old('slots', $council->weekly_slots);
@endphp
<div class="detail">
  <div class="col">
    <section class="card">
      <div class="card-head"><h2>التفاصيل</h2></div>
      <dl class="kv">
        <dt>المعلم</dt><dd><a class="link" href="{{ route('dashboard.teachers.show', $council->teacher) }}">{{ $council->teacher->name }}</a></dd>
        <dt>النوع</dt><dd>{{ $council->type->label() }}</dd>
        <dt>تاريخ البداية</dt><dd class="num">{{ $council->starts_at->toDateString() }}</dd>
        @if($council->ends_at)<dt>تاريخ النهاية</dt><dd class="num">{{ $council->ends_at->toDateString() }}</dd>@endif
        <dt>توقيت المعلم</dt><dd dir="ltr" class="num">{{ Zone::of($council->teacher) }}</dd>
        <dt>اتعمل بواسطة</dt><dd>{{ $council->creator?->name ?? '—' }}</dd>
        <dt>الدفعة الحالية</dt>
        <dd class="num">{{ $current ? $current->doneCount().' / '.$current->sessions_count.' (باقي '.$current->remaining().')' : 'مفيش دفعة مؤكدة' }}</dd>
      </dl>
    </section>

    <section class="card">
      <div class="card-head"><h2>الطلاب <span class="tag"><b>{{ $council->students->count() }}</b></span></h2></div>
      @forelse($council->students as $s)
        <div class="row-link">
          <span class="grow"><b>{{ $s->name }}</b>
            <small>{{ $s->pivot->billable_since ? 'بيتحاسب من '.Zone::show($s->pivot->billable_since, $viewer) : 'لسه ماحضرش حلقة' }}</small></span>
        </div>
      @empty
        <p class="empty">مفيش طلاب.</p>
      @endforelse

      @if($canManage && $addable->isNotEmpty())
        <form method="post" action="{{ route('dashboard.councils.students.add', $council) }}" class="cn-form add-student">
          @csrf
          <h3 class="sub-h">إضافة طالب</h3>
          @include('dashboard.councils._student-picker', ['students' => $addable, 'mode' => 'radio', 'name' => 'student_id', 'checked' => []])
          <div class="form-actions"><button class="btn gold">إضافة للمجلس</button></div>
        </form>
      @endif
    </section>

    <section class="card" id="batches">
      <div class="card-head"><h2>الدفعات</h2></div>
      @forelse($batches as $b)
        <div class="row-link">
          <span class="grow"><b class="num">{{ $b->sessions_count }} حلقة</b>
            <small class="num">{{ $b->status === \App\Enums\BatchStatus::Confirmed ? 'اتعمل '.$b->doneCount().' · باقي '.$b->remaining() : 'مستنية التأكيد' }}</small></span>
          @include('dashboard.partials.status', ['status' => $b->status])
          @if($canManage && $b->status === \App\Enums\BatchStatus::Pending)
            <form method="post" action="{{ route('dashboard.councils.batches.confirm', [$council, $b->id]) }}">@csrf
              <button class="btn gold sm">تأكيد وجدولة الحلقات</button></form>
          @endif
        </div>
      @empty
        <p class="empty">مفيش دفعات. من غير دفعة مؤكدة مفيش حلقات متجدولة.</p>
      @endforelse

      @if($canManage && $council->status === \App\Enums\CouncilStatus::Active)
        <form method="post" action="{{ route('dashboard.councils.batches.store', $council) }}" class="inline-form new-batch" id="new-batch">
          @csrf
          <label class="field"><span>عدد الحلقات في الدفعة الجديدة</span>
            <input type="number" name="sessions_count" min="1" max="200" value="{{ old('sessions_count', 8) }}" required dir="ltr" inputmode="numeric"></label>
          <button class="btn gold">إنشاء دفعة</button>
        </form>
        <p class="muted small">الدفع برّه المنصة. الدفعة بتتجدول بعد ما تتأكد، وتكمّل من اليوم اللي بعد آخر حلقة متجدولة.</p>
      @endif
    </section>

    @if($canManage && $pendingRequests > 0)
      <section class="card attn"><div class="attn-row">
        <span class="grow"><b>في <span class="num">{{ $pendingRequests }}</span> طلب تأجيل مستني قرار</b><small>الحلقة اللي عليها طلب مستني مابتتعتمدش أوتوماتيك.</small></span>
        <a class="btn gold sm" href="{{ route('dashboard.halaqas.index', ['tab' => 'requests']) }}">القرار</a>
      </div></section>
    @endif

    <section class="card flush">
      <div class="card-head pad"><h2>الحلقات <span class="tag"><b>{{ $halaqas->count() }}</b></span></h2></div>
      <p class="muted small pad">المواعيد بتوقيتك: <b dir="ltr">{{ Zone::of($viewer) }}</b></p>
      <table class="table t-people">
        <thead><tr><th>الموعد</th><th>المدة</th><th>الدفعة</th><th>الحالة</th><th></th></tr></thead>
        <tbody>
        @forelse($halaqas as $h)
          @php
            $past = $h->scheduled_at->isPast();
            $open = $h->status === \App\Enums\HalaqaStatus::Scheduled && ! $h->isReported();
            $waiting = $h->isReported() && ! $h->isFullyApproved() && in_array($h->status, [\App\Enums\HalaqaStatus::Held, \App\Enums\HalaqaStatus::NotHeld], true);
          @endphp
          <tr>
            <td class="c-main num">{{ Zone::show($h->scheduled_at, $viewer) }}</td>
            <td class="c-sub num">{{ $h->duration_minutes }} دقيقة{{ $h->is_makeup ? ' · تعويضية' : '' }}{{ $h->rescheduled_from_id && ! $h->is_makeup ? ' · موعد جديد' : '' }}</td>
            <td class="c-hide num">{{ $h->batch_id ? '#'.$h->batch_id : '—' }}</td>
            <td class="c-end">@include('dashboard.partials.status', ['status' => $h->status])
              @if($h->not_held_reason)<small class="muted">{{ $h->not_held_reason->label() }}</small>@endif
              @if($canManage)<a class="muted small" href="{{ route('dashboard.halaqas.show', $h) }}">تفاصيل</a>@endif</td>
            <td class="c-act">
              @if($canManage && $past && $open)
                <a class="btn gold sm" href="{{ route('dashboard.halaqas.record', $h) }}">سجّل</a>
                <a class="btn ghost danger sm" href="{{ route('dashboard.halaqas.teacher-absent', $h) }}">المعلم غايب</a>
              @elseif($canManage && $waiting)
                <a class="btn ghost sm" href="{{ route('dashboard.halaqas.record', $h) }}">عرض / تعديل</a>
                <form method="post" action="{{ route('dashboard.halaqas.approve', $h) }}">@csrf<button class="btn gold sm">اعتماد</button></form>
              @elseif($h->isApproved())
                <span class="muted small">{{ $h->auto_approved ? 'اتعتمدت أوتوماتيك' : 'معتمدة' }}</span>
              @endif
            </td>
          </tr>
        @empty
          <tr><td colspan="5" class="empty">لسه مفيش حلقات متجدولة.</td></tr>
        @endforelse
        </tbody>
      </table>
    </section>
  </div>

  <aside class="col narrow">
    <section class="card sticky">
      <div class="card-head"><h2>المواعيد الأسبوعية</h2></div>
      @if($canManage)
        <form method="post" action="{{ route('dashboard.councils.slots.update', $council) }}" class="cn-form" data-council-form>
          @csrf @method('PUT')
          <p class="muted small">الأوقات بتوقيت المعلم ({{ Zone::of($council->teacher) }}). التعديل بيأثر على <b>الحلقات اللي لسه ماتولّدتش</b> (الدفعات الجاية) بس، والحلقات المتجدولة بالفعل مابتتغيرش.</p>
          <div data-slots>
            @foreach($slots as $i => $s)@include('dashboard.councils._slot-row', ['i' => $i, 'v' => $s])@endforeach
          </div>
          <button type="button" class="btn ghost wide add-child" data-slot-add>+ إضافة موعد</button>
          <template data-slot-template>@include('dashboard.councils._slot-row', ['i' => '__i__', 'v' => []])</template>
          @error('slots')<small class="field-err">{{ $message }}</small>@enderror
          <div class="form-actions"><button class="btn gold">حفظ المواعيد</button></div>
        </form>
      @else
        @foreach($council->weekly_slots as $s)<p>{{ \App\Support\Slots::describe($s) }}</p>@endforeach
      @endif
    </section>
  </aside>
</div>
@if($canManage && $council->status === \App\Enums\CouncilStatus::Active)
  <a class="btn gold decide-fab" href="#new-batch">إنشاء دفعة</a>
@endif
@endsection

@extends('dashboard.layout')
@php
  use App\Support\TeacherAccount;
  use App\Support\Zone;
  use App\Enums\LedgerType;
  $money = fn ($a, $c = null) => TeacherAccount::money($a, $c ?? $currency);
  $canSettle = ! $mixed && $summary['balance'] > 0;
  $errKeys = ['settle', 'amount', 'reason', 'halaqa_id', 'notes', 'payment_method', 'payment_reference', 'payout'];
@endphp
@section('title', 'حساب '.$teacher->name)
@section('crumb')<a href="{{ route('dashboard.teacher-accounts.index') }}">حسابات المعلمين</a> / {{ $teacher->name }}@endsection
@section('heading', 'حساب '.$teacher->name)
@section('keep_heading', '1')
@section('actions')<a class="btn ghost" href="{{ route('dashboard.teachers.show', $teacher) }}">صفحة المعلم</a>@endsection
@section('errors_in_sheet', '1')
@section('content')
@if($mixed)
  <p class="cn-notice acct-mixed" role="alert">الحساب الجاري فيه أكتر من عملة ({{ implode('، ', $summary['currencies']) }}) لإن دولة المعلم اتغيرت. الاعتماد مرفوض لحد ما يتحل ده.</p>
@endif
@unless($teacher->country_id)
  <p class="cn-notice acct-mixed" role="alert">المعلم مالوش دولة متحددة، فمفيش عملة للتسويات الجديدة.</p>
@endunless

<div class="stats acct-stats">
  <div class="stat accent"><small>الرصيد الجاري</small><b class="num @if($summary['balance'] < 0) money-neg @endif">{{ $mixed ? '—' : $money($summary['balance']) }}</b></div>
  <div class="stat"><small>ساعات الحساب الجاري</small><b class="num">{{ $summary['hours'] }}</b></div>
  <div class="stat"><small>مستحق للصرف</small><b class="num">{{ $settlements->whereNull('paid_at')->isEmpty() ? '—' : $settlements->whereNull('paid_at')->map(fn ($s) => $money($s->amount, $s->currency))->implode(' + ') }}</b></div>
</div>

<div class="detail">
  <div class="col">
    <section class="card flush">
      <div class="card-head pad"><h2>الحساب الجاري</h2></div>
      <table class="table t-people">
        <thead><tr><th>الحلقة / السبب</th><th>المجلس</th><th>الدقايق</th><th>المبلغ</th></tr></thead>
        <tbody>
        @forelse($entries as $e)
          <tr>
            <td class="c-main">
              @if($e->type === LedgerType::Adjustment)
                <span class="pill st-postponed">تسوية</span> {{ $e->reason }}
                @if($e->halaqa)<small class="muted num">· حلقة {{ Zone::show($e->halaqa->scheduled_at, $viewer) }}</small>@endif
                <small class="muted">· {{ $e->creator?->name }}</small>
              @else
                <span class="num">{{ $e->halaqa ? Zone::show($e->halaqa->scheduled_at, $viewer) : '—' }}</span>
              @endif
            </td>
            <td class="c-hide">{{ $e->halaqa?->council?->displayName() ?? '—' }}</td>
            <td class="c-hide num">{{ $e->minutes !== null ? rtrim(rtrim((string) $e->minutes, '0'), '.') : '—' }}</td>
            <td class="c-end num @if((float) $e->amount < 0) money-neg @endif">{{ $money($e->amount, $e->currency) }}</td>
          </tr>
        @empty
          <tr><td colspan="4" class="empty">مفيش حاجة في الحساب الجاري.</td></tr>
        @endforelse
        </tbody>
      </table>
    </section>
    @include('dashboard.partials.pager', ['paginator' => $entries])

    <section class="card flush">
      <div class="card-head pad"><h2>سجل الاعتمادات</h2></div>
      @forelse($settlements as $s)
        <div class="h-row acct-settle-row">
          <div class="grow">
            <b class="num">{{ $money($s->amount, $s->currency) }}
              @if($s->isPaid())<span class="pill st-approved">اتصرف</span>@else<span class="pill st-postponed">مستحق للصرف</span>@endif</b>
            <small>اتعتمد <span class="num">{{ Zone::show($s->settled_at, $viewer) }}</span> بواسطة {{ $s->settler?->name }} · <span class="num">{{ $s->entries_count }}</span> بند · <span class="num">{{ $s->hours() }}</span> ساعة</small>
            @if($s->notes)<small>{{ $s->notes }}</small>@endif
            @if($s->isPaid())<small>اتصرف <span class="num">{{ Zone::show($s->paid_at, $viewer) }}</span> بواسطة {{ $s->payer?->name }} · {{ $s->payment_method }}@if($s->payment_reference) · <span class="num" dir="ltr">{{ $s->payment_reference }}</span>@endif</small>@endif
          </div>
          @unless($s->isPaid())
            <div class="h-actions"><button type="button" class="btn gold sm sheet-open" data-sheet-open="payout-{{ $s->id }}">تم الصرف</button></div>
          @endunless
        </div>
      @empty
        <p class="empty">لسه مفيش اعتمادات.</p>
      @endforelse
    </section>
  </div>

  <aside class="col narrow">
    {{-- desktop: plain cards. phones: bottom sheets (opened by the gold button, "تسوية" and "تم الصرف") --}}
    <section class="card acct-sheet" id="settle-sheet" @if($errors->hasAny(['settle', 'notes'])) data-open-on-load @endif>
      <span class="sheet-grab" aria-hidden="true"></span>
      <div class="card-head"><h2>اعتماد الحساب الجاري</h2>
        <button type="button" class="icon sheet-close" data-sheet-close aria-label="إغلاق"><svg viewBox="0 0 24 24"><path d="M6 6l12 12M18 6L6 18"/></svg></button></div>
      <form method="post" action="{{ route('dashboard.teacher-accounts.settle', $teacher) }}" class="cn-form">
        @csrf
        <p class="muted small">كل بنود الحساب الجاري ({{ $entries->total() }} بند · {{ $summary['hours'] }} ساعة) هتتحول لمستحقة للصرف مرة واحدة، والحلقات اللي فيها هتتقفل.</p>
        <p class="total-line num">{{ $mixed ? '—' : $money($summary['balance']) }}</p>
        @if($errors->hasAny(['settle', 'notes']))<p class="sheet-err" role="alert">{{ $errors->first('settle') ?: $errors->first('notes') }}</p>@endif
        <label class="field"><span>ملاحظات <small class="muted">(اختياري)</small></span><textarea name="notes" rows="2" maxlength="1000">{{ old('notes') }}</textarea></label>
        <button class="btn gold wide" @disabled(! $canSettle)>تأكيد اعتماد الحساب</button>
        @unless($canSettle)<p class="muted small">{{ $mixed ? 'فيه أكتر من عملة.' : 'مفيش رصيد موجب يتعتمد.' }}</p>@endunless
      </form>
    </section>

    <section class="card acct-sheet" id="adjust-sheet" @if($errors->hasAny(['amount', 'reason', 'halaqa_id'])) data-open-on-load @endif>
      <span class="sheet-grab" aria-hidden="true"></span>
      <div class="card-head"><h2>تسوية</h2>
        <button type="button" class="icon sheet-close" data-sheet-close aria-label="إغلاق"><svg viewBox="0 0 24 24"><path d="M6 6l12 12M18 6L6 18"/></svg></button></div>
      <form method="post" action="{{ route('dashboard.teacher-accounts.adjust', $teacher) }}" class="cn-form">
        @csrf
        <p class="muted small">تصحيح بعد قفل الحلقة. بيتضاف للحساب الجاري ويتعتمد مع الاعتماد الجاي. موجب بيزوّد للمعلم وسالب بيخصم منه.</p>
        @if($errors->hasAny(['amount', 'reason', 'halaqa_id']))<p class="sheet-err" role="alert">{{ $errors->first('amount') ?: ($errors->first('reason') ?: $errors->first('halaqa_id')) }}</p>@endif
        <label class="field"><span>المبلغ <small class="muted">{{ $teacher->country?->currency_code }} · سالب للخصم</small></span>
          <input name="amount" type="number" step="0.01" dir="ltr" inputmode="decimal" value="{{ old('amount') }}" required></label>
        <label class="field"><span>السبب</span><textarea name="reason" rows="2" maxlength="1000" required>{{ old('reason') }}</textarea></label>
        <label class="field"><span>حلقة مرتبطة <small class="muted">(اختياري)</small></span>
          <select name="halaqa_id"><option value="">من غير</option>
            @foreach($halaqas as $h)<option value="{{ $h->id }}" @selected((int) old('halaqa_id') === $h->id)>{{ Zone::show($h->scheduled_at, $viewer) }} · #{{ $h->id }}</option>@endforeach
          </select></label>
        <button class="btn gold wide" @disabled(! $teacher->country_id)>إضافة التسوية</button>
      </form>
    </section>

    @foreach($settlements->whereNull('paid_at') as $s)
      <section class="card acct-sheet" id="payout-{{ $s->id }}" @if($errors->hasAny(['payment_method', 'payment_reference', 'payout']) && (int) old('settlement') === $s->id) data-open-on-load @endif>
        <span class="sheet-grab" aria-hidden="true"></span>
        <div class="card-head"><h2>تم الصرف</h2>
          <button type="button" class="icon sheet-close" data-sheet-close aria-label="إغلاق"><svg viewBox="0 0 24 24"><path d="M6 6l12 12M18 6L6 18"/></svg></button></div>
        <form method="post" action="{{ route('dashboard.teacher-accounts.payout', $s) }}" class="cn-form">
          @csrf
          <input type="hidden" name="settlement" value="{{ $s->id }}">
          <p class="muted small">الصرف كامل بس (مفيش صرف جزئي): المعلم استلم المبلغ ده كله.</p>
          <p class="total-line num">{{ $money($s->amount, $s->currency) }}</p>
          @if($errors->hasAny(['payment_method', 'payment_reference', 'payout']) && (int) old('settlement') === $s->id)<p class="sheet-err" role="alert">{{ $errors->first() }}</p>@endif
          <label class="field"><span>طريقة الصرف</span><input name="payment_method" maxlength="100" value="{{ (int) old('settlement') === $s->id ? old('payment_method') : '' }}" required></label>
          <label class="field"><span>المرجع <small class="muted">(اختياري)</small></span><input name="payment_reference" maxlength="190" dir="ltr" value="{{ (int) old('settlement') === $s->id ? old('payment_reference') : '' }}"></label>
          <button class="btn gold wide">تأكيد الصرف</button>
        </form>
      </section>
    @endforeach
  </aside>
</div>

<div class="sheet-scrim" data-sheet-scrim></div>
<button type="button" class="btn ghost wide sheet-open" data-sheet-open="adjust-sheet">تسوية</button>
<button type="button" class="btn gold decide-fab sheet-open" data-sheet-open="settle-sheet">اعتماد الحساب الجاري</button>
@endsection

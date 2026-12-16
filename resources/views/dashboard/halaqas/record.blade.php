@extends('dashboard.layout')
@php
  use App\Support\Zone;
  $reported = $halaqa->isReported();
  $held = old('held', $reported ? ($halaqa->status === \App\Enums\HalaqaStatus::Held ? '1' : '0') : '1');
  $fields = [['new', 'حفظ جديد'], ['review', 'مراجعة']];
@endphp
@section('title', $reported ? 'تعديل تقرير حلقة' : 'تسجيل حلقة')
@section('crumb')<a href="{{ route('dashboard.halaqas.index') }}">الحلقات</a> / {{ $reported ? 'تعديل التقرير' : 'تسجيل' }}@endsection
@section('heading', $reported ? 'تعديل التقرير' : 'تسجيل حلقة')
@section('content')
<form method="post" class="cn-form" action="{{ route('dashboard.halaqas.record.store', $halaqa) }}" data-record-form>
  @csrf
  <section class="card">
    <div class="card-head"><h2>{{ $halaqa->council->displayName() }}</h2></div>
    <dl class="kv">
      <dt>المعلم</dt><dd>{{ $halaqa->council->teacher->name }}</dd>
      <dt>الحلقة</dt><dd class="num">{{ Zone::show($halaqa->scheduled_at, $viewer) }}</dd>
      <dt>المدة</dt><dd class="num">{{ $halaqa->duration_minutes }} دقيقة</dd>
    </dl>
    @if($reported)<p class="cn-notice warnish">التقرير ده قدّمه المعلم. أي تعديل بتعمله بيتسجل (مين، إمتى، قبل وبعد).</p>@endif
    <div class="choices">
      <label class="choice ok"><input type="radio" name="held" value="1" @checked((string) $held === '1') data-held><span>الحلقة اتعملت</span></label>
      <label class="choice bad"><input type="radio" name="held" value="0" @checked((string) $held === '0') data-held><span>الحلقة ماتعملتش</span></label>
    </div>
    @error('students')<small class="field-err">{{ $message }}</small>@enderror
    <div data-reason-section @if((string) $held === '1') hidden @endif>
      @php $reason = old('not_held_reason', $halaqa->not_held_reason?->value); @endphp
      <label class="field"><span>سبب إن الحلقة ماتعملتش <small class="muted">لازم</small></span>
        <select name="not_held_reason">
          <option value="">اختار السبب</option>
          @foreach(\App\Enums\NotHeldReason::cases() as $r)<option value="{{ $r->value }}" @selected($reason === $r->value)>{{ $r->label() }}</option>@endforeach
        </select>
        @error('not_held_reason')<small class="field-err">{{ $message }}</small>@enderror</label>
      <p class="muted small">المعلم أو الأكاديمية: بتتعمل حلقة تعويض أوتوماتيك في آخر الدفعة. الطالب: الحلقة بتضيع من غير تعويض.</p>
    </div>
  </section>

  <div data-held-section>
    @foreach($halaqa->council->students as $i => $s)
      @php
        $a = $existing[$s->id] ?? null;
        $stop = $stops[$s->id];
        $val = fn (string $f, ?string $prefill = null) => old("students.$i.$f", $a?->$f ?? $prefill);
        $status = old("students.$i.status", $a?->status?->value ?? 'present');
      @endphp
      <section class="card">
        <div class="card-head"><h2>{{ $s->name }}</h2></div>
        <input type="hidden" name="students[{{ $i }}][student_id]" value="{{ $s->id }}">
        <div class="chips att-chips">
          @foreach(\App\Enums\AttendanceStatus::cases() as $st)
            <label class="chip"><input type="radio" name="students[{{ $i }}][status]" value="{{ $st->value }}" @checked($status === $st->value)><span>{{ $st->label() }}</span></label>
          @endforeach
        </div>
        @foreach($fields as [$key, $label])
          @php $pre = $stop[$key]; @endphp
          <div class="rng">
            <b>{{ $label }}</b>
            <label class="field"><span>من سورة</span><input type="number" min="1" max="114" dir="ltr" inputmode="numeric" name="students[{{ $i }}][{{ $key }}_from_surah]" value="{{ $val($key.'_from_surah', $pre['surah'] ?? null) }}"></label>
            <label class="field"><span>آية</span><input type="number" min="1" max="286" dir="ltr" inputmode="numeric" name="students[{{ $i }}][{{ $key }}_from_ayah]" value="{{ $val($key.'_from_ayah', $pre['ayah'] ?? null) }}"></label>
            <label class="field"><span>إلى سورة</span><input type="number" min="1" max="114" dir="ltr" inputmode="numeric" name="students[{{ $i }}][{{ $key }}_to_surah]" value="{{ $val($key.'_to_surah') }}"></label>
            <label class="field"><span>آية</span><input type="number" min="1" max="286" dir="ltr" inputmode="numeric" name="students[{{ $i }}][{{ $key }}_to_ayah]" value="{{ $val($key.'_to_ayah') }}"></label>
            @if($pre && ! $a)<small class="muted rng-hint">«من» متملية من آخر وقفة للطالب.</small>@endif
          </div>
        @endforeach
        <label class="field"><span>التقييم</span>
          <select name="students[{{ $i }}][rating]">
            <option value="">من غير تقييم</option>
            @php $rated = old("students.$i.rating", $a?->rating?->value); @endphp
            @foreach(\App\Enums\Rating::cases() as $r)<option value="{{ $r->value }}" @selected($rated === $r->value)>{{ $r->label() }}</option>@endforeach
          </select></label>
        <label class="field"><span>ملاحظة <small class="muted">اختياري</small></span><textarea name="students[{{ $i }}][note]" rows="2" maxlength="1000">{{ $val('note') }}</textarea></label>
      </section>
    @endforeach
  </div>

  <div class="form-actions">
    <button class="btn gold" name="approve" value="1">{{ $reported ? 'حفظ التعديل واعتماد' : 'تسجيل واعتماد' }}</button>
    <button class="btn ghost" name="approve" value="0">{{ $reported ? 'حفظ التعديل بس' : 'حفظ من غير اعتماد' }}</button>
    <a class="btn ghost" href="{{ route('dashboard.halaqas.index') }}">رجوع</a>
  </div>
</form>
@endsection

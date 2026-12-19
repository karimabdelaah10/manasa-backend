@extends('dashboard.layout')
@php
  use App\Support\Labels as L;
  $p = $r->payload; $u = $r->user;
  $prefs = function ($x) {
    return [
      'نوع الحلقة' => L::HALAQA_TYPE[$x['type']] ?? '—',
      'يدرّسه' => L::TEACHER_GENDER[$x['teacher_gender']] ?? '—',
      'الأيام' => L::list($x['days'] ?? [], L::DAYS),
      'الأوقات' => L::list($x['times'] ?? [], L::TIMES),
    ];
  };
@endphp
@section('title', $r->reference)
@section('crumb')<a href="{{ route('dashboard.applications.index') }}">طلبات الالتحاق</a> / {{ $r->reference }}@endsection
@section('heading'){{ $u->name }}@endsection
@section('keep_heading', '1')
@if($r->isOpen())@section('errors_in_sheet', '1')@endif
@section('actions')@include('dashboard.partials.status', ['status' => $r->status])@endsection
@section('content')
<div class="detail">
  <div class="col">
    <section class="card">
      <div class="card-head"><h2>{{ $r->type->value === 'student' ? 'صاحب الحساب' : 'بيانات المعلم' }}</h2>
        <span class="muted">اتقدّم {{ \App\Support\Zone::local($r->created_at, auth()->user())->translatedFormat('j F Y، g:i a') }}</span></div>
      <dl class="kv">
        <dt>الموبايل</dt><dd dir="ltr" class="num">{{ $u->country_code }} {{ $u->phone }}</dd>
        @if($u->whatsapp)<dt>واتساب</dt><dd dir="ltr" class="num">{{ $u->whatsapp }}</dd>@endif
        @if($u->email)<dt>الإيميل</dt><dd dir="ltr">{{ $u->email }}</dd>@endif
        @if($u->country)<dt>البلد</dt><dd>{{ $u->country->name_ar }}</dd>@endif
        @if($u->country && $u->hourly_rate !== null)<dt>سعر الساعة</dt><dd>{{ $u->formattedRate() }}</dd>@endif
        @if($u->gender)<dt>النوع</dt><dd>{{ L::GENDER[$u->gender] ?? $u->gender }}</dd>@endif
        @if($r->type->value === 'student')<dt>بيسجّل</dt><dd>{{ L::FOR[$p['for']] ?? '' }}</dd>@endif
      </dl>
    </section>

    @if($r->type->value === 'student')
      @if(!empty($p['self']))
        <section class="card">
          <div class="card-head"><h2>هو نفسه كطالب</h2></div>
          <dl class="kv">
            <dt>السن</dt><dd>{{ L::AGE_RANGE[$p['self']['age_range']] ?? '' }}</dd>
            <dt>المحفوظ</dt><dd>{{ $p['self']['memorized_juz'] }} جزء</dd>
            @if(!empty($p['self']['goals']))<dt>الهدف</dt><dd>{{ implode('، ', $p['self']['goals']) }}</dd>@endif
            @foreach($prefs($p['self']['preferences']) as $k => $v)<dt>{{ $k }}</dt><dd>{{ $v }}</dd>@endforeach
          </dl>
        </section>
      @endif
      @foreach($p['children'] ?? [] as $i => $c)
        <section class="card">
          <div class="card-head"><h2>{{ $c['name'] }}</h2>
            <span class="tag">رقم الطالب <b class="num">{{ $c['student_number'] }}</b></span></div>
          <dl class="kv">
            <dt>السن</dt><dd>{{ $c['age'] }} سنين · {{ $c['gender'] === 'male' ? 'ولد' : 'بنت' }}</dd>
            <dt>المحفوظ</dt><dd>{{ $c['memorized_juz'] }} جزء</dd>
            @foreach($prefs($c['preferences']) as $k => $v)<dt>{{ $k }}</dt><dd>{{ $v }}</dd>@endforeach
          </dl>
        </section>
      @endforeach
    @else
      <section class="card">
        <div class="card-head"><h2>المؤهلات</h2></div>
        <dl class="kv">
          <dt>المحفوظ</dt><dd>{{ $p['memorized_juz'] }} جزء</dd>
          <dt>إجازة</dt><dd>{{ !empty($p['has_ijazah']) ? 'عنده إجازة' : 'مفيش' }}</dd>
          @if(!empty($p['riwayat']))<dt>الروايات</dt><dd>{{ implode('، ', $p['riwayat']) }}</dd>@endif
          <dt>الخبرة</dt><dd>{{ $p['years_experience'] }} سنين</dd>
          <dt>بيدرّس</dt><dd>{{ L::list($p['teaches'] ?? [], L::TEACHES) }}</dd>
          <dt>ساعات في الأسبوع</dt><dd>{{ $p['hours_per_week'] }}</dd>
        </dl>
        @if(!empty($p['bio']))<p class="bio">{{ $p['bio'] }}</p>@endif
      </section>
      <section class="card">
        <div class="card-head"><h2>المواعيد المتاحة</h2></div>
        <div class="week">
          @foreach([6, 0, 1, 2, 3, 4, 5] as $d)
            <div class="day"><b>{{ L::DAYS[$d] }}</b>
              @foreach(L::SLOTS as $k => $lbl)
                <span @class(['slot', 'on' => in_array($k, $p['availability'][$d] ?? [])])>{{ $lbl }}</span>
              @endforeach
            </div>
          @endforeach
        </div>
      </section>
      <section class="card">
        <div class="card-head"><h2>الملفات</h2></div>
        @foreach($r->files as $f)
          @php $url = route('dashboard.applications.file', [$r, $f]); @endphp
          <div class="file">
            <span class="file-kind">{{ $f->kind === 'recitation' ? 'التلاوة' : 'الإجازة' }}</span>
            @if($f->isAudio())
              <audio controls preload="none" src="{{ $url }}"></audio>
            @else
              <a class="btn ghost" href="{{ $url }}" target="_blank" rel="noopener">فتح {{ $f->original_name }}</a>
            @endif
          </div>
        @endforeach
        <p class="muted small">المطلوب في التلاوة: أول عشر آيات من سورة مريم.</p>
      </section>
    @endif
  </div>

  <aside class="col narrow">
    {{-- desktop: sticky card. phones (css/js): a bottom sheet opened by the gold button below --}}
    <section @class(['card', 'sticky', 'decision' => $r->isOpen()]) id="decision" @if($r->isOpen() && $errors->any()) data-open-on-load @endif>
      @if($r->isOpen())<span class="sheet-grab" aria-hidden="true"></span>@endif
      <div class="card-head"><h2>القرار</h2>
        @if($r->isOpen())<button type="button" class="icon sheet-close" data-decision-close aria-label="إغلاق"><svg viewBox="0 0 24 24"><path d="M6 6l12 12M18 6L6 18"/></svg></button>@endif</div>
      @if($r->isOpen())
        <form method="post" action="{{ route('dashboard.applications.review', $r) }}" class="decide">
          @csrf
          <div class="choices">
            <label class="choice ok"><input type="radio" name="decision" value="approved" required @checked(old('decision') === 'approved')><span>قبول</span></label>
            <label class="choice warn"><input type="radio" name="decision" value="needs_info" @checked(old('decision') === 'needs_info')><span>محتاج استكمال</span></label>
            <label class="choice bad"><input type="radio" name="decision" value="rejected" @checked(old('decision') === 'rejected')><span>رفض</span></label>
          </div>
          @if($errors->any())<p class="sheet-err" role="alert">{{ $errors->first() }}</p>@endif
          <label class="field"><span>ملاحظة <small class="muted">(لازم مع الرفض أو الاستكمال)</small></span>
            <textarea name="note" rows="4">{{ old('note', $r->review_note) }}</textarea></label>
          <button class="btn gold wide">تسجيل القرار</button>
          @if($r->type->value === 'student' && count($p['children'] ?? []))
            <p class="muted small">القبول بيفعّل صاحب الحساب وكل الأطفال اللي في الطلب.</p>
          @endif
        </form>
      @else
        <p>{{ $r->status->label() }} بواسطة <b>{{ $r->reviewer?->name }}</b><br><span class="muted">{{ $r->reviewed_at?->translatedFormat('j F Y، g:i a') }}</span></p>
        @if($r->review_note)<p class="bio">{{ $r->review_note }}</p>@endif
      @endif
      @if($r->status->value === 'needs_info' && $r->review_note)
        <p class="muted small">آخر ملاحظة: {{ $r->review_note }}</p>
      @endif
    </section>
  </aside>
</div>
@if($r->isOpen())
  <div class="sheet-scrim" data-decision-scrim></div>
  <button type="button" class="btn gold decide-fab" data-decision-open aria-controls="decision" aria-expanded="false">تسجيل القرار</button>
@endif
@endsection

@extends('dashboard.layout')
@section('title', $admin->name)
@section('crumb')<a href="{{ route('dashboard.admins.index') }}">الأدمنز</a> / {{ $admin->name }}@endsection
@section('heading'){{ $admin->name }}@endsection
@section('keep_heading', '1')
@section('actions')@include('dashboard.partials.status', ['status' => $admin->status])@endsection
@section('content')
<div class="detail">
  <div class="col">
    <section class="card">
      <div class="card-head"><h2>البيانات</h2></div>
      <dl class="kv">
        <dt>الموبايل</dt><dd dir="ltr" class="num">{{ $admin->country_code }} {{ $admin->phone }}</dd>
        @if($admin->email)<dt>الإيميل</dt><dd dir="ltr">{{ $admin->email }}</dd>@endif
        <dt>الدولة</dt><dd>{{ $admin->country?->name_ar ?? '—' }}</dd>
        <dt>المعلمين الحاليين</dt><dd class="num">{{ $current->count() }}</dd>
      </dl>
    </section>

    <section class="card">
      <div class="card-head"><h2>معلميه الحاليين</h2></div>
      @forelse($current as $row)
        <a class="row-link" href="{{ route('dashboard.teachers.show', $row->teacher) }}">
          <span class="grow"><b>{{ $row->teacher->name }}</b><small>من {{ $row->starts_at->translatedFormat('j F Y') }} · {{ $row->teacher->country?->name_ar ?? 'من غير دولة' }}</small></span>
          @include('dashboard.partials.status', ['status' => $row->teacher->status])
        </a>
      @empty
        <p class="empty">مفيش معلمين تحت الأدمن ده.</p>
      @endforelse
    </section>

    <section class="card">
      <div class="card-head"><h2>إضافة معلمين</h2></div>
      @if($candidates->isEmpty())
        <p class="empty">مفيش معلمين متاحين للإضافة.</p>
      @else
        <form method="post" action="{{ route('dashboard.admins.assign', $admin) }}">
          @csrf
          <p class="muted small">المعلم اللي عند أدمن تاني بيتنقل هنا، ومسؤولية الأدمن القديم عليه بتتقفل.</p>
          <div class="pick-list">
            @foreach($candidates as $t)
              <label class="pick"><input type="checkbox" name="teachers[]" value="{{ $t->id }}" @checked(in_array($t->id, old('teachers', [])))>
                <span><b>{{ $t->name }}</b><small>{{ $t->currentAssignment?->admin ? 'عند '.$t->currentAssignment->admin->name : 'من غير أدمن' }}</small></span></label>
            @endforeach
          </div>
          <div class="form-actions"><button class="btn gold">تعيين المعلمين المختارين</button></div>
        </form>
      @endif
    </section>

    <section class="card">
      <div class="card-head"><h2>استبدال الأدمن</h2></div>
      <p class="muted small">لو الأدمن ده هيمشي: كل معلميه الحاليين ({{ $current->count() }}) بيتنقلوا للبديل مرة واحدة.</p>
      <form method="post" action="{{ route('dashboard.admins.replace', $admin) }}" class="inline-form">
        @csrf
        <label class="field"><span>الأدمن البديل</span>
          <select name="replacement_id" required>
            <option value="">اختار</option>
            @foreach($others as $o)<option value="{{ $o->id }}" @selected((int) old('replacement_id') === $o->id)>{{ $o->name }}</option>@endforeach
          </select></label>
        <button class="btn gold" onclick="return confirm('نقل كل معلمي {{ $admin->name }} للبديل؟')">استبدال ونقل المعلمين</button>
      </form>
    </section>
  </div>

  <aside class="col narrow">
    <section class="card sticky">
      <div class="card-head"><h2>إجراءات</h2></div>
      @include('dashboard.partials.account-actions', ['account' => $admin, 'canStatus' => $canStatus, 'canReset' => $canReset])
      <form method="post" action="{{ route('dashboard.admins.remove-role', $admin) }}" onsubmit="return confirm('شيل صلاحية الأدمن من {{ $admin->name }}؟')" class="acct-actions">
        @csrf
        <button class="btn ghost danger" @disabled($current->isNotEmpty())>شيل صلاحية الأدمن</button>
      </form>
      @if($current->isNotEmpty())<p class="muted small">مينفعش تشيل الصلاحية قبل ما تنقل معلميه لأدمن تاني (استبدال الأدمن).</p>@endif
    </section>
  </aside>
</div>
@endsection

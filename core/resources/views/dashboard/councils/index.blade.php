@extends('dashboard.layout')
@section('title', 'المجالس')
@section('heading', 'المجالس')
@section('content')
<form class="filters" method="get">
  <label class="field filter-field"><span class="sr">المعلم</span>
    <select name="teacher" onchange="this.form.submit()">
      <option value="">كل المعلمين</option>
      @foreach($teachers as $t)<option value="{{ $t->id }}" @selected($teacherId === $t->id)>{{ $t->name }}</option>@endforeach
    </select></label>
  <div class="seg" role="tablist">
    @foreach([null => 'الكل', 'individual' => 'فردي', 'group' => 'جماعي'] as $k => $label)
      <a href="{{ request()->fullUrlWithQuery(['type' => $k, 'page' => null]) }}" @class(['on' => $type === $k])>{{ $label }}</a>
    @endforeach
  </div>
  <a class="btn gold desk-only" href="{{ route('dashboard.councils.create') }}">إنشاء مجلس</a>
</form>

<section class="card flush">
  <table class="table t-people">
    <thead><tr><th>المجلس</th><th>المعلم</th><th>النوع</th><th>الطلاب</th><th>الحلقة الجاية</th><th>الدفعة الحالية</th><th>الحالة</th></tr></thead>
    <tbody>
    @forelse($councils as $c)
      @php $b = $c->currentBatch(); @endphp
      <tr onclick="location.href='{{ route('dashboard.councils.show', $c) }}'">
        <td class="c-main"><a href="{{ route('dashboard.councils.show', $c) }}"><b>{{ $c->displayName() }}</b></a></td>
        <td class="c-sub">{{ $c->teacher->name }} · {{ $c->type->label() }} · <span class="num">{{ $c->students_count }}</span> طالب</td>
        <td class="c-hide">{{ $c->type->label() }}</td>
        <td class="c-hide num">{{ $c->students_count }}</td>
        <td class="c-hide num">{{ $c->next_at ? \App\Support\Zone::show($c->next_at, $viewer) : '—' }}</td>
        <td class="c-end2 num">{{ $b ? $b->doneCount().' / '.$b->sessions_count : 'مفيش دفعة' }}</td>
        <td class="c-end">@include('dashboard.partials.status', ['status' => $c->status])</td>
      </tr>
    @empty
      <tr><td colspan="7" class="empty">مفيش مجالس لسه.</td></tr>
    @endforelse
    </tbody>
  </table>
</section>
@include('dashboard.partials.pager', ['paginator' => $councils])
<a class="btn gold decide-fab" href="{{ route('dashboard.councils.create') }}">إنشاء مجلس</a>
@endsection

@extends('dashboard.layout')
@section('title', 'الطلاب')
@section('heading', 'الطلاب')
@section('content')
<form class="filters" method="get">
  <label class="search">
    <svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="6.5"/><path d="M20 20l-4.2-4.2"/></svg>
    <input name="q" value="{{ $q }}" placeholder="اسم، موبايل، أو رقم الطالب">
  </label>
  <a class="btn gold desk-only" href="{{ route('dashboard.students.create') }}">إضافة طالب أو أسرة</a>
</form>

@forelse($families as $f)
  <section class="card family">
    <a class="row-link family-owner" href="{{ route('dashboard.students.show', $f) }}">
      <span class="grow"><b>{{ $f->name }}</b>
        <small><span dir="ltr" class="num">{{ $f->country_code }} {{ $f->phone }}</span>
          · {{ $f->roles->pluck('name')->contains('student') ? ($f->children->isNotEmpty() ? 'بيدرس هو وأطفاله' : 'بيدرس') : 'ولي أمر' }}</small></span>
      @include('dashboard.partials.status', ['status' => $f->status])
    </a>
    @foreach($f->children as $kid)
      <a class="row-link family-kid" href="{{ route('dashboard.students.show', $f) }}">
        <span class="grow"><b>{{ $kid->name }}</b><small>{{ $kid->gender === 'male' ? 'ولد' : ($kid->gender === 'female' ? 'بنت' : '') }}{{ $kid->birth_date ? ' · '.$kid->birth_date->age.' سنة' : '' }}</small></span>
        <span class="tag">رقم الطالب <b class="num">{{ $kid->student_number }}</b></span>
        @include('dashboard.partials.status', ['status' => $kid->status])
      </a>
    @endforeach
  </section>
@empty
  <section class="card"><p class="empty">مفيش طلاب بالشكل ده.</p></section>
@endforelse
@include('dashboard.partials.pager', ['paginator' => $families])
<a class="btn gold decide-fab" href="{{ route('dashboard.students.create') }}">إضافة طالب أو أسرة</a>
@endsection

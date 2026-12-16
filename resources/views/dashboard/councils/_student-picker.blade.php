{{-- searchable list of students; $students, $mode = 'radio' | 'checkbox', $name, $checked (ids) --}}
<div data-picker data-mode="{{ $mode }}">
  <label class="search picker-search">
    <svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="6.5"/><path d="M20 20l-4.2-4.2"/></svg>
    <input type="search" placeholder="دوّر بالاسم أو الموبايل أو رقم الطالب" data-picker-search autocomplete="off">
  </label>
  <div class="pick-list" data-picker-list>
    @forelse($students as $s)
      <label class="pick" data-picker-item data-text="{{ $s->name }} {{ $s->phone }} {{ $s->student_number }}">
        <input type="{{ $mode }}" name="{{ $name }}" value="{{ $s->id }}" @checked(in_array($s->id, $checked ?? []))>
        <span><b>{{ $s->name }}</b><small class="num" dir="ltr">{{ $s->student_number ?: $s->phone }}</small></span>
      </label>
    @empty
      <p class="empty">مفيش طلاب متاحين.</p>
    @endforelse
  </div>
</div>

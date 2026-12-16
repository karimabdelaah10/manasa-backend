{{-- lesson preferences: the same four fields as the site's application. $p = field-name prefix, $v = old values --}}
@php
  use App\Support\Labels as L;
  $pick = fn (array $list, $x) => in_array((string) $x, array_map('strval', $list), true);
@endphp
<div class="cn-grid">
  <label class="field"><span>نوع الحلقة</span>
    <select name="{{ $p }}[type]" required>
      @foreach(L::HALAQA_TYPE as $k => $label)<option value="{{ $k }}" @selected(($v['type'] ?? 'any') === $k)>{{ $label }}</option>@endforeach
    </select></label>
  <label class="field"><span>يدرّسه</span>
    <select name="{{ $p }}[teacher_gender]" required>
      @foreach(L::TEACHER_GENDER as $k => $label)<option value="{{ $k }}" @selected(($v['teacher_gender'] ?? 'any') === $k)>{{ $label }}</option>@endforeach
    </select></label>
</div>
<div class="field"><span>الأيام المناسبة</span>
  <div class="chips">
    @foreach([6, 0, 1, 2, 3, 4, 5] as $d)
      <label class="chip"><input type="checkbox" name="{{ $p }}[days][]" value="{{ $d }}" @checked($pick($v['days'] ?? [], $d))><span>{{ L::DAYS[$d] }}</span></label>
    @endforeach
  </div></div>
<div class="field"><span>الأوقات المناسبة</span>
  <div class="chips">
    @foreach(L::TIMES as $k => $label)
      <label class="chip"><input type="checkbox" name="{{ $p }}[times][]" value="{{ $k }}" @checked($pick($v['times'] ?? [], $k))><span>{{ $label }}</span></label>
    @endforeach
  </div></div>

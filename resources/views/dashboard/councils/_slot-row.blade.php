{{-- one weekly slot: day + time + duration (minutes); $i is the row index or __i__ in the template --}}
<div class="slot-row" data-slot>
  <label class="field"><span>اليوم</span>
    <select name="slots[{{ $i }}][day]" required>
      @foreach(\App\Support\Labels::DAYS as $d => $label)
        <option value="{{ $d }}" @selected((string) ($v['day'] ?? '6') === (string) $d)>{{ $label }}</option>
      @endforeach
    </select></label>
  <label class="field"><span>الوقت</span>
    <input type="time" name="slots[{{ $i }}][time]" value="{{ $v['time'] ?? '18:00' }}" required dir="ltr"></label>
  <label class="field"><span>المدة (دقيقة)</span>
    <input type="number" name="slots[{{ $i }}][duration]" value="{{ $v['duration'] ?? 60 }}" min="15" max="240" step="5" required dir="ltr" inputmode="numeric"></label>
  <button type="button" class="btn ghost danger sm slot-remove" data-slot-remove aria-label="مسح الموعد">مسح</button>
</div>

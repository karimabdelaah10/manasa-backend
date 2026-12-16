{{-- one child of the family. $i = index (or __i__ in the template), $v = old values --}}
<section class="card child-card" data-child>
  <div class="card-head"><h2>طفل <span data-child-n></span></h2>
    <button type="button" class="icon" data-child-remove aria-label="شيل الطفل" title="شيل الطفل"><svg viewBox="0 0 24 24"><path d="M6 6l12 12M18 6L6 18"/></svg></button></div>
  <div class="cn-grid">
    <label class="field cn-wide"><span>اسم الطفل</span><input name="children[{{ $i }}][name]" value="{{ $v['name'] ?? '' }}" required minlength="2" maxlength="120" autocomplete="off"></label>
    <label class="field"><span>السن</span><input name="children[{{ $i }}][age]" type="number" min="4" max="17" value="{{ $v['age'] ?? '' }}" required dir="ltr" inputmode="numeric"></label>
    <label class="field"><span>النوع</span>
      <select name="children[{{ $i }}][gender]" required>
        <option value="male" @selected(($v['gender'] ?? '') === 'male')>ولد</option>
        <option value="female" @selected(($v['gender'] ?? '') === 'female')>بنت</option>
      </select></label>
    <label class="field"><span>المحفوظ (أجزاء)</span><input name="children[{{ $i }}][memorized_juz]" type="number" min="0" max="30" value="{{ $v['memorized_juz'] ?? 0 }}" required dir="ltr" inputmode="numeric"></label>
  </div>
  @include('dashboard.students._prefs', ['p' => "children[$i][preferences]", 'v' => $v['preferences'] ?? []])
</section>

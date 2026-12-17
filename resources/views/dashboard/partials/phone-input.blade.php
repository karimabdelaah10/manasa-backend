{{-- number + country-code select, same order and look as manasa-frontend/login.html (+20 is the default) --}}
@php
  $selected = old('country_code', '+20');
  $hasSelected = $countries->contains(fn ($c) => $c->phone_code === $selected);
@endphp
<div class="ph-control">
  <input id="{{ $id }}" name="phone" type="tel" inputmode="tel" value="{{ old('phone') }}" required maxlength="20" dir="ltr"
         @if(! empty($autofocus)) autofocus @endif autocomplete="{{ $autocomplete ?? 'off' }}">
  <select name="country_code" aria-label="كود الدولة">
    @foreach($countries as $c)
      <option value="{{ $c->phone_code }}" @selected($hasSelected ? $c->phone_code === $selected : $loop->first)>{{ $c->phone_code }} {{ $c->name_ar }}</option>
    @endforeach
  </select>
</div>

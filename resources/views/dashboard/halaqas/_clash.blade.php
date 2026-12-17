{{-- brief 100: the teacher has another halaqa at the chosen time. Nothing was saved; ticking the box and saving again continues. --}}
@if(session('clashes'))
  <div class="clash-warn" role="alert">
    <strong>تعارض: المعلم عنده حلقة تانية في الوقت ده</strong>
    <ul>@foreach(session('clashes') as $line)<li class="num">{{ $line }}</li>@endforeach</ul>
    <label class="check"><input type="checkbox" name="confirm_clash" value="1"> <span>كمّل رغم التعارض</span></label>
  </div>
@endif

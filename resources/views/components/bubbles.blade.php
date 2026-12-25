{{-- Rising bubbles and maple leaves for animated red sections (decorative only). --}}
<div class="bubbles" aria-hidden="true">@for($i=0;$i<10;$i++)<i @class(['leaf'=>$i%3===1]) style="left:{{ $i*10+3 }}%;animation-delay:{{ $i*.8 }}s;--s:{{ [18,14,22,12,20,16,24,13,19,15][$i] }}px"></i>@endfor</div>

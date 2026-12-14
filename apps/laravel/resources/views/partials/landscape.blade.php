<svg class="landscape" viewBox="0 0 740 315" fill="none" aria-hidden="true" xmlns="http://www.w3.org/2000/svg">
<defs>
    <linearGradient id="glow" x2="0" y2="1"><stop stop-color="#60cfab"/><stop offset=".8" stop-color="#b8e696"/></linearGradient>
    <linearGradient id="sun" x2="0" y2="1"><stop stop-color="#fff5ac"/><stop offset="1" stop-color="#ffb84a"/></linearGradient>
    <linearGradient id="haze"><stop stop-color="#074d42"/><stop offset=".48" stop-color="#074d42" stop-opacity="0"/></linearGradient>
    <pattern id="windows" width="9" height="10" patternUnits="userSpaceOnUse"><path d="M1 0v6" stroke="#fff2a8" stroke-opacity=".48" stroke-width="3"/></pattern>
    <pattern id="terrace" width="120" height="14" patternUnits="userSpaceOnUse" patternTransform="rotate(-14)"><path d="M0 0h120" stroke="#a3db68" stroke-width="3"/></pattern>
    <g id="palm" fill="currentColor">
        <path d="M-8 1Q8-51 0-100Q14-62 1 1Z"/><path d="M0-96Q-29-121-54-89L-38-99L-39-94L-27-100L-28-96L-18-99Z M1-96Q-41-102-37-61L-30-78V-71L-20-86L-18-82L-10-91Z M0-96Q-17-79-6-60L-5-76L-3-73L-2-86L2-85Z M1-96Q22-136 51-108L39-111L40-108L28-110L31-106L19-107Z M1-96Q37-113 47-75L30-89L31-84L20-93L20-89Z M1-96Q28-90 23-61L17-75L16-70L11-84L10-80Z M1-96Q-23-141-45-113L-31-118L-33-114L-20-115L-21-111L-10-110Z M1-96Q-11-126 17-138L8-126H13L4-116H9Z"/>
    </g>
    <g id="column"><path d="M0 0h10v48H0z" fill="#fff0c1"/><path d="M6 0h4v48H6z" fill="#c59760"/><path d="M-2 1h14M-1 4h12m-13 43h14" stroke="#ffdd91" stroke-width="3"/></g>
    <g id="bird"><path d="M0 0q6-1 10 5 3-8 11-9" stroke="#125949" stroke-width="2.3" stroke-linecap="round"/></g>
</defs>
<path fill="url(#glow)" d="M0 0h740v315H0z"/>
<g stroke="#fffcc1" opacity=".26"><circle cx="471" cy="121" r="145"/><circle cx="471" cy="121" r="121"/><circle cx="471" cy="121" r="99"/></g>
<circle cx="471" cy="121" r="83" fill="url(#sun)"/>
<g fill="#e4f3bb" class="clouds"><path d="M100 107h289q-28-3-56-5c-11-17-26-11-32-10-22-37-65-24-74-1q-16-1-23 10Z"/><path d="M509 82h236l-58-6q-7-12-22-9c-12-27-49-31-61-5q-24-7-37 14Z"/><path d="M335 56h89l-28-3q-11-8-23 0z"/></g>
<path fill="#62b99a" d="M0 201 163 101l139 60 81-41 70 36 147-38 128-30 12 196H0z"/>
<path fill="#368e78" d="M0 201 172 124l133 53 154-29 80 30 201-58v179H0z"/>
<g class="birds"><use href="#bird" x="360" y="79"/><use href="#bird" transform="translate(388 95) scale(.68)"/><use href="#bird" transform="translate(329 62) scale(.8)"/></g>
@foreach([[211,47,23],[241,72,21],[268,58,27],[299,85,30],[334,107,22],[362,61,38],[405,82,24],[434,56,24],[486,69,26],[520,89,26],[550,124,32],[587,85,24],[615,152,35],[655,116,25],[685,92,36],[719,144,29]] as [$x,$h,$w])
<g transform="translate({{ $x }} {{ 207-$h }})" fill="{{ $loop->even?'#216c62':'#388d7b' }}">
    <path d="M0 0h{{ $w }}v{{ $h }}H0Z M4 0v-6h{{ $w-8 }}v6"/><path d="M{{ $w-9 }} 0v-17" stroke="#216c62" stroke-width="2"/>
    <path fill="#104e4c" d="M0 0h9v{{ $h }}H0z"/><rect x="11" y="3" width="{{ $w-12 }}" height="{{ $h-3 }}" fill="url(#windows)"/>
</g>
@endforeach
<path d="M0 187q132-19 254 12t486-9v125H0z" fill="#146350"/>
<g transform="translate(450 127)">
    <path d="M0 11v-79" stroke="#82553b" stroke-width="2.5"/><circle cy="-69" r="3" fill="#fff5af"/>
    <g class="flag-fabric"><path fill="#1161a9" d="M1-67c22-9 35 9 59 0v31c-24 9-37-9-59 0z"/><path fill="#ee5642" d="M1-51c22-9 35 9 59 0v15c-24 9-37-9-59 0z"/><path d="M1-67v31l23-16z" fill="white"/><circle cx="9" cy="-52" r="4" fill="#ffc02c"/></g>
    <path fill="#b77a4a" d="M-110 37h220v65h-220z"/><path fill="#fed68c" d="M-116 29h232v11h-232zM-110 44h220v3h-220zM-110 86h220v12h-220z"/>
    @for($i=-5;$i<=5;$i++)<path d="M{{ $i*19-5 }} 54h10v25h-10z" fill="#194f4c"/>@endfor
    <path d="M-70 30h140v62H-70z" fill="#73523d"/>
    @for($i=0;$i<8;$i++)<use href="#column" x="{{ -68+$i*18 }}" y="41"/>@endfor
    <path fill="#fff5cc" d="M-87 32 0-4l87 36v6H-87z"/><path d="M-71 30 0 1l71 29Z" fill="#dfa061"/><path d="M-60 28 0 5l60 23Z" fill="#f9cf87"/><circle cx="0" cy="19" r="8" stroke="#c08d57" stroke-width="2"/>
    <path d="M-81 40H81M-83 92H83M-87 98H87M-91 104H91" stroke="#ffe9af" stroke-width="4"/>
</g>
<path d="M0 197Q250 175 418 235L740 178v137H0z" fill="#488e4d"/>
<path d="M250 200q105 6 250 58L244 226z" fill="#a3cc56"/>
<path d="M124 315q320-123 616-92v92Z" fill="#aed562"/><path d="M215 315q261-107 525-88v88Z" fill="#6fb853"/>
<path d="M313 315q261-112 427-81v81Z" fill="#27845d"/><path d="M313 315q261-112 427-81v81Z" fill="url(#terrace)"/>
<use href="#palm" transform="translate(313 252) scale(.79)" color="#0b503e"/><use href="#palm" transform="translate(265 250) scale(.56)" color="#165c44"/>
<path d="M0 219q255-21 487 96H0z" fill="#0a5843"/><path d="M0 223q271 7 414 92H0z" fill="#084a3d"/>
<use href="#palm" transform="translate(607 274) scale(.87)" color="#125c45"/><use href="#palm" transform="translate(701 270) scale(-1.44 1.44)" color="#073f37"/>
<path d="M457 315q48-29 76-24 21-22 51-17 32-32 63-18 31-25 50-14 20-29 43-26v99z" fill="#073f37"/>
<path fill="url(#haze)" d="M0 0h740v315H0z"/>
</svg>

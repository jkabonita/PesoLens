@php
$paths=[
'card'=>'M3 5h18v14H3z M3 10h18 M7 15h3',
'info'=>'M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0 M12 11v6 M12 7v.2',
'coin'=>'M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0 M8 7h6a2.5 2.5 0 1 1 0 5H9h6a2.5 2.5 0 0 1 0 5H8 M10 7v10 M12 5v2 M12 17v2',
'up-right'=>'M6 18 18 6 M7 6h11v11',
'briefcase'=>'M3 7h18v13H3z M9 7V4h6v3 M3 11l9 3 9-3 M12 13v2',
'close'=>'M6 6l12 12M6 18 18 6',
'book'=>'M2 8l10-5 10 5-10 5z M6 11v5l6 3 6-3v-5 M22 8v8',

'person'=>'M16 8a4 4 0 1 1-8 0 4 4 0 0 1 8 0 M4 21v-2a5 5 0 0 1 5-5h6a5 5 0 0 1 5 5v2',
'grid'=>'M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z',
'wallet'=>'M20 7V5a2 2 0 0 0-2-2H5a3 3 0 0 0 0 6h15v11H5a3 3 0 0 1-3-3V6 M20 12h-5v4h5 M17 14h.01',
'chart'=>'M4 3v17h17 M8 15l4-5 4 2 5-7',
'exchange'=>'M3 7h17l-4-4 M21 17H4l4 4 M20 7l-4 4 M4 17l4-4',
'layers'=>'m12 3 10 5-10 5L2 8z M2 12l10 5 10-5 M2 16l10 5 10-5',
'bank'=>'m3 8 9-5 9 5z M3 21h18 M5 11v7 M10 11v7 M14 11v7 M19 11v7',
'fuel'=>'M4 21V5h9v16 M2 21h13 M4 11h9 M16 7l3 3v7a2 2 0 0 0 4 0v-5l-5-6',
'news'=>'M4 3h13v17H4z M17 8h4v10a2 2 0 0 1-4 0 M7 7h7 M7 11h7 M7 15h4',
'calculator'=>'M6 2h12v20H6z M9 6h6 M9 11h.01 M15 11h.01 M9 15h.01 M15 15h.01 M9 18h.01 M15 18h.01',
'shield'=>'M12 2 3 6v6c0 5 9 10 9 10s9-5 9-10V6z m-5 10 3 3 6-6',
'pin'=>'M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 1 1 16 0 M15 10a3 3 0 1 1-6 0 3 3 0 0 1 6 0',
'search'=>'M21 21l-5-5 M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0',
'spark'=>'M10 4Q11 12 19 13Q11 14 10 22Q9 14 1 13Q9 12 10 4Z M19 2v6 M16 5h6',
'arrow'=>'M5 12h14 m-6-6 6 6-6 6',
'check'=>'m5 12 4 4L19 6',
];
@endphp
<svg class="ui-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $paths[$name] ?? $paths['grid'] }}"/></svg>

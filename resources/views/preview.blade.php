<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Atlas · Route preview</title>
<style>
:root{--ink:#21251f;--muted:#61665f;--border:#d9dcd4;--accent:#b14c28;--paper:#f9f9f6;--mono:ui-monospace,"SFMono-Regular",Consolas,monospace}
*{box-sizing:border-box}
body{margin:0;color:var(--ink);background:var(--paper);font:14px/1.5 system-ui,sans-serif}
button,input,select{font:inherit;color:inherit;background:white;border:1px solid var(--border);border-radius:6px;padding:7px 11px;min-width:0}
button,select{cursor:pointer}
button:hover,nav a:hover{background:#e6e8df}
:focus-visible{outline:2px solid var(--accent);outline-offset:2px}
svg{width:18px;height:18px;vertical-align:middle;fill:none;stroke:currentColor;stroke-width:1.65;stroke-linecap:round;stroke-linejoin:round}
header,nav a,.bar,form,.stats,.brand{display:flex;align-items:center;gap:10px}
header{height:68px;justify-content:space-between;padding:0 28px;background:#25362f;color:white}
.brand{font-weight:600;font-size:22px;letter-spacing:-.6px}
.brand svg{width:36px;height:36px;color:#fed498}
.brand small{margin-left:8px;padding-left:17px;border-left:1px solid #637269;color:#dfe6df;font:14px system-ui;letter-spacing:0}
.local{font:12px var(--mono);color:#dfe6df}
.local:before{content:"";display:inline-block;width:7px;height:7px;background:#b7dfa7;border-radius:50%;margin-right:9px}
.layout{display:grid;grid-template-columns:252px minmax(0,1fr);min-height:calc(100vh - 68px)}
aside{padding:32px 18px;background:#f0f1ec;border-right:1px solid var(--border)}
h2{font-size:13px;margin:0 6px 14px;font-weight:600}
h2 span{float:right;color:var(--muted);font:12px var(--mono)}
aside input{width:100%;font-size:13px;margin-bottom:14px;background:#fff}
nav a{display:flex;text-decoration:none;color:#454a44;padding:11px;border-radius:6px;font:13px var(--mono);overflow-wrap:anywhere}
nav a[aria-current]{background:#dbe4da;color:#1e493c;font-weight:600}
nav svg{width:16px;flex:none}
main{padding:32px clamp(22px,3vw,58px);min-width:0}
h1{font-size:clamp(26px,2.4vw,40px);letter-spacing:-.04em;margin:0 0 5px;line-height:1.2}
.address{font:13px var(--mono);color:var(--muted);overflow-wrap:anywhere}
.address b{color:#286548}
.bar{justify-content:space-between;flex-wrap:wrap}
.stats{gap:25px;color:var(--muted);font-size:12px}
.stats strong{display:block;color:var(--ink);font:600 16px/1.5 var(--mono)}
.panels{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;margin-top:26px}
article{background:white;border:1px solid var(--border);border-radius:9px;overflow:hidden}
article .bar{border-bottom:1px solid var(--border);padding:11px 14px;background:#f4f5f1}
article select{font-weight:600;background:transparent;border:none;padding:4px 0}
article button{font-size:12px;padding:5px 9px}
article button svg{width:15px;margin-right:6px}
pre{margin:0;overflow:auto;white-space:pre-wrap;overflow-wrap:anywhere;height:clamp(355px,calc(100vh - 365px),900px);font:13px/1.7 var(--mono);padding:20px;color:#303931;tab-size:2}
pre b{color:#a94725}
pre i{color:#256451;font-style:normal}
footer{padding:12px 16px;border-top:1px solid var(--border);color:var(--muted);font:12px var(--mono)}
.notice{margin-top:18px;display:flex;gap:10px;font-size:13px;align-items:flex-start;color:#7b4524}
.notice svg{flex:none}
form{margin-top:24px;align-items:end;flex-wrap:wrap}
label{font-size:13px}
form input{display:block;margin-top:6px;max-width:100%}
form button{color:white;background:#254c3f;border-color:#254c3f}
form button:hover{background:#14382d}
[hidden]{display:none!important}
@media(max-width:1000px){.layout{grid-template-columns:200px minmax(0,1fr)}.panels{grid-template-columns:1fr}.stats{gap:15px}pre{height:350px}}
@media(max-width:720px){header{height:58px;padding:0 16px}.layout{display:block}aside{padding:16px;border:none}h2{display:none}aside input{margin-bottom:6px}nav{display:flex;overflow:auto}nav a{white-space:nowrap}main{padding:24px 16px}.brand small{font-size:12px}pre{font-size:12px;padding:14px}form label{width:100%}form input{width:100%}}
</style>
</head>
<body>
<header>
<div class="brand"><svg viewBox="0 0 36 36" aria-hidden="true"><path d="M2 30 16 5q2-3 4 0l14 25H2ZM9 30l9-16 9 16M5 24l6-1 7 3 6-4 5 1"/></svg>Atlas <small>Route preview</small></div>
<span class="local">Local</span>
</header>
<div class="layout">
<aside>
<h2>Routes <span>{{ count($rows) }}</span></h2>
<input type="search" id="filter" aria-label="Filter routes" placeholder="Filter routes…">
<nav aria-label="Atlas routes">
@foreach($rows as $row)
<a href="?page={{ rawurlencode($row['name']) }}" title="/{{ $row['uri'] }}" @if($row===$selected) aria-current="page" @endif>
<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 3h9l5 5v13H5zM14 3v6h5M9 13h6M9 17h4"/></svg>{{ $row['name'] }}</a>
@endforeach
</nav>
</aside>
<main>
@if(!$selected)
<h1>No named Atlas routes</h1><p>Add <code>->name('guide')->atlas()</code> to a GET route to preview it.</p>
@else
@php($primary = $reports['markdown'] ?? $reports['json'] ?? null)
<div class="bar">
<div>
<h1>{{ $primary['title'] ?? $selected['name'] }}</h1>
<span class="address"><b>GET</b> /{{ $selected['uri'] }}</span>
</div>
@if($primary)
<div class="stats"><div>Content root<strong>{{ $primary['root'] }}</strong></div><div>Locale<strong>{{ $primary['locale'] }}</strong></div><div>Query key<strong>{{ $selected['query'] }}</strong></div></div>
@endif
</div>
@if($params)
<form method="get">
<input type="hidden" name="page" value="{{ $selected['name'] }}">
@foreach($params as $key=>$value)
<label>{{ $key }}<input name="params[{{ $key }}]" value="{{ $value }}"></label>
@endforeach
<button>Preview route</button>
</form>
@endif
@if($error)<p role="alert">{{ $error }}</p>@endif
@if($reports)
<div class="panels">
@foreach(['Left','Right'] as $side)
<article>
<div class="bar">
<select aria-label="{{ $side }} format">
@foreach($reports as $format=>$report)
<option value="{{ $format }}" @selected($loop->index===($side==='Left'?0:1))>{{ ['html'=>'HTML source','markdown'=>'Markdown','json'=>'JSON'][$format] }}</option>
@endforeach
</select>
<button type="button"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="8" y="8" width="13" height="13" rx="2"/><path d="M16 5V3H3v13h2"/></svg><span>Copy</span></button>
</div>
<pre tabindex="0"></pre><footer></footer>
</article>
@endforeach
</div>
@endif
@foreach(array_unique($warnings) as $warning)
<div class="notice"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 7v.5"/></svg>{{ $warning }}</div>
@endforeach
@endif
</main>
</div>
<script>
const reports={{ Illuminate\Support\Js::from($reports) }};
document.querySelector('#filter').oninput=event=>{
    const needle=event.target.value.toLowerCase();
    document.querySelectorAll('nav a').forEach(a=>a.hidden=!(a.textContent+a.title).toLowerCase().includes(needle));
};
document.querySelectorAll('article').forEach(panel=>{
    const select=panel.querySelector('select'), pre=panel.querySelector('pre');
    function display(){
        const report=reports[select.value];
        const pattern={html:/(<[^>]+>)/g,markdown:/^(#{1,6} .+|---|[a-z]+: )/gm,json:/("(?:[^"\\]|\\.)*":)/g}[select.value];
        pre.replaceChildren();
        report.body.split(pattern).forEach((part,i)=>{
            if(i%2===0) pre.append(part);
            else {
                const node=document.createElement(select.value==='html'?'i':'b');
                node.textContent=part;
                pre.append(node);
            }
        });
        pre.scrollTop=0;
        panel.querySelector('footer').textContent=report.bytes.toLocaleString()+' bytes · '+report.tokens.toLocaleString()+' tokens · '+report.counter;
    }
    select.onchange=display;
    display();
    panel.querySelector('button').onclick=async()=>{
        const label=panel.querySelector('button span');
        try {await navigator.clipboard.writeText(reports[select.value].body);label.textContent='Copied';}
        catch {label.textContent='Copy unavailable';}
        setTimeout(()=>label.textContent='Copy',1600);
    };
});
</script>
</body>
</html>

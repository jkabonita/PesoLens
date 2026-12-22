(() => {
    'use strict';
    const find = selector => document.querySelector(selector);
    const time = new Intl.DateTimeFormat('en-PH', {timeZone:'Asia/Manila',hour:'numeric',minute:'2-digit'});
    const tick = () => { find('#manila-time').textContent = time.format(new Date()) + ' PHT'; };
    tick();
    setInterval(tick, 30000);
    const menu = find('.menu-toggle');
    document.addEventListener('click', e => {
        if (menu.getAttribute('aria-expanded') === 'true' && !e.target.closest('.menu-toggle,#mobile-nav')) menu.click();
    });
    const dialog = find('#ask-dialog'), form = find('#ask-form'), input = form.querySelector('input'), answer = find('#answer');
    document.querySelectorAll('[data-ask]').forEach(button => button.addEventListener('click', () => { dialog.showModal(); input.focus(); }));
    find('[data-close-ask]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', event => {
        const r = dialog.getBoundingClientRect();
        if (event.target === dialog && (event.clientX < r.left || event.clientX > r.right || event.clientY < r.top || event.clientY > r.bottom)) dialog.close();
    });
    dialog.querySelectorAll('.samples button').forEach(button => button.addEventListener('click', () => {
        input.value = button.textContent;
        form.requestSubmit();
    }));
    let pending;
    const node = (parent, tag, text) => {
        const el = document.createElement(tag);
        el.textContent = text;
        parent.append(el);
        return el;
    };
    form.addEventListener('submit', async event => {
        event.preventDefault();
        pending?.abort();
        const request = pending = new AbortController();
        answer.textContent = 'Checking public records…';
        const timer = setTimeout(() => request.abort(), 16000);
        try {
            const res = await fetch('/tools/ask', {method:'POST', credentials:'same-origin', signal:request.signal, headers:{'X-CSRF-TOKEN':find('meta[name=csrf-token]').content, 'Content-Type':'application/json', Accept:'application/json'}, body:JSON.stringify({question:input.value.trim()})});
            if (!res.ok) throw new Error(res.status === 419 ? 'Your session expired. Reload the page and try again.' : res.status === 429 ? 'Please wait a minute before asking again.' : 'Try a short question about a public figure or rate.');
            const data = await res.json();
            if (pending !== request) return;
            answer.replaceChildren();
            if (data.answered_at) {
                const asOf = node(answer, 'small', 'Answered from PesoLens records at ' + new Intl.DateTimeFormat('en-PH', {timeZone:'Asia/Manila', dateStyle:'medium', timeStyle:'short'}).format(new Date(data.answered_at)) + ' PHT');
                asOf.className = 'ask-as-of';
            }
            if (data.summary) {
                const summary = node(answer, 'section', '');
                summary.className = 'ask-summary';
                node(summary, 'strong', 'AI summary · Groq');
                node(summary, 'p', data.summary);
            }
            node(answer, 'strong', data.message);
            for (const item of data.answers) {
                const card = node(answer, 'article', '');
                if (item.stale) card.classList.add('saved-answer');
                node(card, 'strong', item.title);
                node(card, 'p', item.text);
                const link = node(card, 'a', item.source + ' ↗');
                link.href = item.url;
                link.target = '_blank'; link.rel = 'noopener';
                node(card,'a','See details').href = item.path;
                node(card,'small', item.check);
            }
        } catch (error) {
            if (pending === request) answer.textContent = error.name === 'Error' ? error.message : 'Could not reach the records. Please try again.';
        } finally { clearTimeout(timer); }
    });
    const chart = find('#trend-chart');
    if (!chart) return;
    const series = JSON.parse(find('#series-data').textContent);
    const indicator = find('#trend-series'), slider = find('#trend-index');
    const ranges = [...document.querySelectorAll('[data-range]')];
    const month = (date, long) => new Date(date + 'T00:00:00').toLocaleDateString('en-US',{month:'short',year:long?'numeric':'2-digit'});
    let count = 12, points = [], format;
    const svg = (tag, attrs, value) => {
        const el = document.createElementNS('http://www.w3.org/2000/svg',tag);
        for (const [name,v] of Object.entries(attrs)) el.setAttribute(name,v);
        if (value) el.textContent = value;
        chart.append(el);
        return el;
    };
    function inspect(index) {
        const point = points[index];
        slider.value = index;
        const value = format(point.value), date = month(point.period,true);
        find('#point-value').textContent = value;
        find('#point-date').textContent = date;
        slider.setAttribute('aria-valuetext',date + ', ' + value);
        find('#trend-marker').setAttribute('transform','translate(' + point.x + ' ' + point.y + ')');
    }
    function draw() {
        const width = chart.clientWidth, key = indicator.value;
        if (width <= 50) return;
        const reserves = key === 'international-reserves';
        const rows = series[key].slice(-count);
        format = val => reserves ? '$' + (val / 1000).toFixed(2) + 'B' : Number(val).toFixed(key==='inflation'?1:2) + '%';
        const unit = reserves ? 1000 : 1;
        const values = rows.map(row => row.value / unit);
        const min = Math.floor(Math.min(...values)), max = Math.max(min + 1, Math.ceil(Math.max(...values)));
        const last = Math.max(1, rows.length - 1);
        const selected = slider.max == last ? Number(slider.value) : last;
        chart.replaceChildren();
        const defs = svg('defs',{});
        defs.innerHTML = '<linearGradient id="trend-shade" x2="0" y2="1"><stop stop-color="#00aa80" stop-opacity=".26"/><stop offset="1" stop-color="#00aa80" stop-opacity=".02"/></linearGradient>';
        for (let i=0; i<=4; i++) {
            const y = 8 + 30*i;
            const label = +(max - (max-min)*i/4).toFixed(2) + (reserves?'B':'%');
            svg('text',{x:0,y:y+4},label);
            svg('path',{d:'M39 ' + y + 'H' + (width-9),stroke:'#dfeae5','stroke-dasharray':'3 4'});
        }
        points = rows.map((row,i) => ({...row, x:39 + (width-51)*i/last, y:8 + 120*(max-values[i])/(max-min)}));
        const n = Math.min(rows.length-1,Math.floor((width-55)/65));
        for(let i=0; i<=n; i++) {
            const point = points[Math.round(i*last/Math.max(n,1))];
            svg('text',{x:point.x,y:151,'text-anchor':i===0?'start':i===n?'end':'middle'},month(point.period));
        }
        const path = 'M' + points.map(p=>p.x+' '+p.y).join('L');
        svg('path',{d:path+'V128H39Z',fill:'url(#trend-shade)'});
        svg('path',{d:path,'stroke-linejoin':'round',stroke:'#008263','stroke-width':2.7,fill:'none',pathLength:1,class:'line-reveal'});
        svg('circle',{id:'trend-marker',r:5.5,stroke:'white','stroke-width':2.5,fill:'#008263'});
        chart.setAttribute('aria-label', indicator.selectedOptions[0].text + ', ' + rows.length + ' monthly observations. Use the slider for values.');
        slider.max = rows.length-1;
        inspect(Math.min(selected,rows.length-1));
    }
    slider.addEventListener('input', () => inspect(Number(slider.value)));
    const pointAt = e => {
        const part = (e.clientX - chart.getBoundingClientRect().left - 39) / (chart.clientWidth - 51);
        if (points.length) inspect(Math.round(Math.max(0,Math.min(1,part))*(points.length-1)));
    };
    chart.addEventListener('pointerdown',pointAt);
    chart.addEventListener('pointermove',pointAt);
    ranges.forEach(button => button.addEventListener('click', () => {
        count = Number(button.dataset.range);
        ranges.forEach(b=>b.setAttribute('aria-pressed', String(b===button)));
        slider.max=0;
        draw();
    }));
    indicator.addEventListener('change',()=>{ slider.max=0; draw(); });
    new ResizeObserver(draw).observe(chart);
})();

(() => {
    const menu = document.querySelector('.explore-menu');
    document.addEventListener('click', event => { if (menu && !menu.contains(event.target)) menu.open = false; });
    document.addEventListener('keydown', event => { if (event.key === 'Escape' && menu?.open) { menu.open = false; menu.querySelector('summary').focus(); } });
})();

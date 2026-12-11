(() => {
    'use strict';
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const root = document.documentElement;
    const motionButton = document.querySelector('.motion-toggle');
    let motionPaused = reducedMotion.matches;
    try { motionPaused = reducedMotion.matches || localStorage.getItem('sahodcheck-motion') === 'paused'; } catch (_) { /* Storage may be unavailable. */ }
    function applyMotion() {
        root.classList.toggle('motion-paused', motionPaused);
        motionButton?.setAttribute('aria-pressed', String(motionPaused));
        motionButton?.setAttribute('aria-label', motionPaused ? 'Resume decorative motion' : 'Pause decorative motion');
        if (motionButton) motionButton.title = motionPaused ? 'Resume decorative motion' : 'Pause decorative motion';
    }
    applyMotion();
    motionButton?.addEventListener('click', () => {
        motionPaused = !motionPaused;
        applyMotion();
        try { localStorage.setItem('sahodcheck-motion', motionPaused ? 'paused' : 'running'); } catch (_) { /* Keep in-memory preference. */ }
    });
    reducedMotion.addEventListener('change', event => { motionPaused = event.matches; applyMotion(); });
    const form = document.getElementById('scenario-form');
    const panels = [...document.querySelectorAll('[data-panel]')];
    const stepButtons = [...document.querySelectorAll('[data-step]')];
    let currentStep = 1;
    let visitedStep = 1;
    function validatePanel(panel) {
        for (const field of panel.querySelectorAll('input, select')) {
            if (!field.checkValidity()) { field.reportValidity(); return false; }
        }
        return true;
    }
    function goToStep(number, focus = true) {
        if (number > currentStep && !validatePanel(panels[currentStep - 1])) return;
        if (number > visitedStep + 1) number = visitedStep + 1;
        visitedStep = Math.max(visitedStep, number);
        currentStep = number;
        panels.forEach(panel => {
            panel.hidden = Number(panel.dataset.panel) !== number;
            panel.classList.toggle('step-enter', !panel.hidden);
        });
        stepButtons.forEach(button => {
            const step = Number(button.dataset.step);
            button.classList.toggle('active', step === number);
            button.classList.toggle('complete', step < number);
            if (step === number) button.setAttribute('aria-current', 'step');
            else button.removeAttribute('aria-current');
        });
        const bar = document.querySelector('.form-progress span');
        if (bar) bar.style.width = (number / panels.length * 100) + '%';
        if (focus) {
            const heading = panels[number - 1].querySelector('legend');
            heading.tabIndex = -1;
            heading.focus({ preventScroll: true });
        }
    }
    if (form) {
        document.querySelector('.calculator-card')?.classList.add('guided');
        goToStep(1, false);
        document.querySelectorAll('[data-next]').forEach(button => button.addEventListener('click', () => goToStep(Number(button.dataset.next))));
        stepButtons.forEach(button => button.addEventListener('click', () => goToStep(Number(button.dataset.step))));
        form.addEventListener('invalid', event => {
            const panel = event.target.closest('[data-panel]');
            if (panel?.hidden) goToStep(Number(panel.dataset.panel));
        }, true);
        form.addEventListener('submit', event => {
            if (currentStep < panels.length) { event.preventDefault(); goToStep(currentStep + 1); return; }
            for (const panel of panels) {
                if ([...panel.querySelectorAll('input,select')].some(field => !field.checkValidity())) {
                    event.preventDefault(); goToStep(Number(panel.dataset.panel)); validatePanel(panel); return;
                }
            }
            const submit = form.querySelector('[type="submit"]');
            submit.disabled = true;
            submit.textContent = 'Building your picture…';
            submit.setAttribute('aria-busy', 'true');
        });
    }
    function updateSummary() {
        const household = document.getElementById('household')?.value;
        const earners = document.getElementById('earners')?.value;
        const summary = document.querySelector('[data-household-summary]');
        if (summary) summary.textContent = earners + ' earner(s) supporting ' + household + ' people. You can adjust this at any time.';
        const days = document.getElementById('paid_days')?.value;
        document.querySelectorAll('[data-paid-days]').forEach(button => {
            const selected = button.dataset.paidDays === days;
            button.classList.toggle('active', selected);
            button.setAttribute('aria-pressed', String(selected));
        });
    }
    document.querySelectorAll('[data-adjust]').forEach(button => button.addEventListener('click', () => {
        const input = document.getElementById(button.dataset.for);
        const value = Number(input.value) || Number(input.min);
        input.value = Math.min(Number(input.max), Math.max(Number(input.min), value + Number(button.dataset.adjust)));
        updateSummary();
    }));
    document.querySelectorAll('[data-paid-days]').forEach(button => button.addEventListener('click', () => {
        document.getElementById('paid_days').value = button.dataset.paidDays;
        updateSummary();
    }));
    form?.addEventListener('input', updateSummary);
    updateSummary();
    document.querySelectorAll('[data-series-button]').forEach(button => button.addEventListener('click', () => {
        const target = button.dataset.seriesButton;
        document.querySelectorAll('[data-series-button]').forEach(item => {
            item.classList.toggle('active', item === button);
            item.setAttribute('aria-pressed', String(item === button));
        });
        document.querySelectorAll('[data-series]').forEach(element => {
            const active = element.dataset.series === target;
            element.classList.toggle('chart-toggle-hidden', !active);
            element.classList.toggle('chart-toggle-enter', active);
        });
    }));
    const tip = document.getElementById('chart-tooltip');
    document.querySelectorAll('.chart-point').forEach(point => {
        point.addEventListener('mouseenter', event => {
            if (!tip) return;
            tip.textContent = point.dataset.tip;
            tip.style.display = 'block';
            tip.style.left = Math.min(event.pageX + 12, window.scrollX + window.innerWidth - 175) + 'px';
            tip.style.top = event.pageY - 44 + 'px';
        });
        point.addEventListener('mouseleave', () => { if (tip) tip.style.display = 'none'; });
    });
    const menuToggle = document.querySelector('.menu-toggle');
    const mobileMenu = document.getElementById('mobile-nav');
    function closeMenu() {
        if (!mobileMenu || !menuToggle) return;
        mobileMenu.hidden = true;
        menuToggle.setAttribute('aria-expanded', 'false');
        menuToggle.setAttribute('aria-label', 'Open navigation');
    }
    menuToggle?.addEventListener('click', () => {
        mobileMenu.hidden = !mobileMenu.hidden;
        menuToggle.setAttribute('aria-expanded', String(!mobileMenu.hidden));
        menuToggle.setAttribute('aria-label', mobileMenu.hidden ? 'Open navigation' : 'Close navigation');
    });
    mobileMenu?.querySelectorAll('a').forEach(link => link.addEventListener('click', closeMenu));
    document.addEventListener('keydown', event => { if (event.key === 'Escape' && mobileMenu && !mobileMenu.hidden) { closeMenu(); menuToggle?.focus(); } });
    if ('IntersectionObserver' in window) {
        const reveal = new IntersectionObserver(entries => entries.forEach(entry => {
            if (entry.isIntersecting) { entry.target.classList.add('is-visible'); reveal.unobserve(entry.target); }
        }), { threshold: 0.07 });
        document.querySelectorAll('.metric-card,.panel,.rate-card,.section-head').forEach((element, index) => {
            if (!motionPaused) { element.classList.add('reveal-ready'); element.style.setProperty('--reveal-delay', (index % 4 * 35) + 'ms'); }
            reveal.observe(element);
        });
        const navigation = [...document.querySelectorAll('.nav-shell nav a')];
        const sections = new IntersectionObserver(entries => entries.forEach(entry => {
            if (entry.isIntersecting) navigation.forEach(link => link.classList.toggle('active', link.hash === '#' + entry.target.id));
        }), { rootMargin: '-15% 0px -65% 0px' });
        document.querySelectorAll('section[id]').forEach(section => sections.observe(section));
    }
})();

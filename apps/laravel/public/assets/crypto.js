document.querySelectorAll('[data-crypto-asset]').forEach(asset => {
    const figures = [...asset.querySelectorAll('[data-chart-range]')];
    const switcher = asset.querySelector('[data-chart-switch]');
    if (switcher) {
        switcher.hidden = false;
        switcher.querySelectorAll('button').forEach(button => button.addEventListener('click', () => {
            figures.forEach(figure => { figure.hidden = figure.dataset.chartRange !== button.dataset.chartHours; });
            switcher.querySelectorAll('button').forEach(other => other.setAttribute('aria-pressed', String(other === button)));
        }));
    }
    figures.forEach(figure => {
        const points = JSON.parse(figure.querySelector('[data-chart-points]').textContent);
        const slider = figure.querySelector('[data-chart-slider]');
        const output = figure.querySelector('[data-chart-output]');
        const marker = figure.querySelector('[data-chart-marker]');
        const update = () => {
            const point = points[Number(slider.value)];
            output.textContent = `${point.time} · USD ${point.price.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 6 })}`;
            slider.setAttribute('aria-valuetext', output.textContent);
            marker.setAttribute('cx', point.x); marker.setAttribute('cy', point.y);
        };
        figure.querySelector('[data-chart-controls]').hidden = false;
        slider.addEventListener('input', update);
        update();
    });
});

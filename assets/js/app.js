(function () {
    'use strict';

    const css = getComputedStyle(document.documentElement);
    const token = (name) => css.getPropertyValue('--' + name).trim();
    const number = (v, digits = 1) => Number(v).toLocaleString('en-IN', { maximumFractionDigits: digits });

    /* ---------- Small page behaviours ---------- */

    document.querySelectorAll('[data-autosubmit]').forEach((el) => el.addEventListener('change', () => el.form.submit()));
    document.querySelectorAll('[data-print]').forEach((el) => el.addEventListener('click', () => window.print()));
    document.querySelectorAll('form[method="post"]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) {
                event.preventDefault();
                return;
            }
            const button = form.querySelector('button:not([type="button"])');
            button.disabled = true;
            if (form.dataset.busy) {
                button.textContent = form.dataset.busy + '…';
            }
        });
    });
    // Coming back with the browser's Back button must not leave a dead form.
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) {
            window.location.reload();
        }
    });

    /* ---------- Charts ---------- */

    /** Vertical guide under the pointer, and the name and value of a limit line. */
    const guides = {
        id: 'guides',
        afterDatasetsDraw(chart) {
            const { ctx, chartArea: area, scales } = chart;
            const active = chart.tooltip && chart.tooltip.getActiveElements();
            if (chart.config.type === 'line' && active && active.length) {
                ctx.save();
                ctx.strokeStyle = token('ink-2');
                ctx.lineWidth = 1;
                ctx.beginPath();
                ctx.moveTo(active[0].element.x, area.top);
                ctx.lineTo(active[0].element.x, area.bottom);
                ctx.stroke();
                ctx.restore();
            }
            const limit = chart.$limit;
            if (limit) {
                const y = scales.y.getPixelForValue(limit.value);
                ctx.save();
                ctx.fillStyle = token('ink-2');
                ctx.font = '550 13px Archivo, sans-serif';
                ctx.textAlign = 'right';
                ctx.textBaseline = y - area.top < 20 ? 'top' : 'bottom';
                ctx.fillText(limit.label + ' ' + number(limit.value), area.right, y + (y - area.top < 20 ? 4 : -4));
                ctx.restore();
            }
        },
    };

    function datasets(cfg) {
        const few = cfg.labels.length < 2;
        const sets = cfg.series.map((s) => {
            const color = token(s.color);
            if (cfg.type === 'bar') {
                return { label: s.name, data: s.data, backgroundColor: color, maxBarThickness: 24, borderRadius: { topLeft: 4, topRight: 4 }, categoryPercentage: 0.9, barPercentage: 0.9 };
            }
            const unusual = s.unusual || [];
            return {
                label: s.name, data: s.data, borderColor: color, borderWidth: 2, tension: 0.2, borderCapStyle: 'round', borderJoinStyle: 'round',
                pointRadius: s.data.map((_, i) => (unusual[i] ? 5 : few ? 4 : 0)),
                pointHoverRadius: 5, pointHitRadius: 12,
                pointBackgroundColor: s.data.map((_, i) => (unusual[i] ? token('critical') : color)),
                pointBorderColor: token('surface'), pointBorderWidth: 2, clip: 6,
            };
        });
        if (cfg.limit) {
            sets.push({ label: cfg.limit.label, data: cfg.labels.map(() => cfg.limit.value), type: 'line', borderColor: token('ink-2'), borderWidth: 1.5, borderDash: [6, 4], pointRadius: 0, pointHoverRadius: 0, order: 1 });
        }
        return sets;
    }

    function makeChart(canvas, cfg) {
        const font = { family: 'Archivo, sans-serif', size: 13 };
        const chart = new Chart(canvas, {
            type: cfg.type || 'line',
            data: { labels: cfg.labels, datasets: datasets(cfg) },
            plugins: [guides],
            options: {
                responsive: true, maintainAspectRatio: false, animation: false,
                interaction: { mode: 'index', intersect: false },
                scales: {
                    x: { grid: { display: false }, border: { color: '#c2c2c2' }, ticks: { font, color: token('ink-2'), maxRotation: 0, autoSkip: true, autoSkipPadding: 24 } },
                    y: {
                        beginAtZero: !!cfg.zero, max: cfg.max, grace: cfg.max ? 0 : '5%', border: { display: false }, grid: { color: '#e4eaec' },
                        ticks: { font, color: token('ink-2'), maxTicksLimit: 6, callback: (v) => number(v) },
                    },
                },
                plugins: {
                    legend: { display: cfg.series.length > 1, align: 'start', labels: { font, color: token('ink'), boxWidth: 18, boxHeight: 2, filter: (item) => !cfg.limit || item.text !== cfg.limit.label } },
                    tooltip: {
                        backgroundColor: token('ink'), titleFont: font, bodyFont: font, padding: 10, displayColors: cfg.series.length > 1,
                        callbacks: {
                            label: (item) => item.dataset.label + ': ' + number(item.parsed.y) + ' ' + cfg.unit,
                            footer: (items) => (chart.$unusual && chart.$unusual[items[0].dataIndex] ? 'Unusual reading' : ''),
                        },
                    },
                },
            },
        });
        chart.$limit = cfg.limit;
        chart.$unusual = cfg.series[0].unusual;
        return chart;
    }

    function updateChart(chart, cfg) {
        chart.data.labels = cfg.labels;
        chart.data.datasets = datasets(cfg);
        chart.$limit = cfg.limit;
        chart.$unusual = cfg.series[0].unusual;
        chart.update('none');
    }

    if (window.Chart) {
        document.querySelectorAll('canvas[data-chart]').forEach((c) => makeChart(c, JSON.parse(c.dataset.chart)));
        // Labels are drawn on canvas, so draw again once the font has arrived.
        document.fonts.ready.then(() => Object.values(Chart.instances).forEach((c) => c.update('none')));
    }

    /* ---------- Live dashboard ---------- */

    const root = document.getElementById('dashboard');
    if (!root) {
        return;
    }
    const $ = (id) => document.getElementById(id);
    const live = (name) => root.querySelector(`[data-live="${name}"]`);
    const csrf = document.querySelector('meta[name="csrf"]').content;
    const TICK_MS = 2500;
    const ANALYSE_EVERY_HOURS = 24;
    const charts = {};
    let snap = JSON.parse($('snapshot').textContent);
    let running = false;
    let timer = null;
    let queue = Promise.resolve();

    const status = (text) => { $('sim-status').textContent = text; };

    function timeLabel(text) {
        return new Date(text.replace(' ', 'T')).toLocaleString('en-IN', { day: 'numeric', month: 'short', hour: 'numeric', hour12: true });
    }

    function chartConfig(kind) {
        const p = snap.points;
        const names = { output: 'Output TDS', input: 'Input TDS', reduction: 'TDS reduction' };
        const cfg = {
            labels: p.map((x) => timeLabel(x.t)), unit: kind === 'reduction' ? '%' : 'ppm',
            series: [{ name: names[kind], color: kind === 'input' ? 'raw' : 'pure', data: p.map((x) => x[kind]), unusual: p.map((x) => x.anomaly) }],
        };
        if (kind !== 'input') {
            cfg.limit = { value: snap.limits[kind], label: kind === 'output' ? 'Limit' : 'Minimum' };
        }
        return cfg;
    }

    function render() {
        live('clock').textContent = snap.clock;
        live('litres').textContent = number(snap.litres_today);
        if (snap.last) {
            live('input').textContent = number(snap.last.input, 0);
            live('output').textContent = number(snap.last.output, 0);
            live('reduction').textContent = snap.last.reduction.toFixed(1);
            live('uv').textContent = snap.last.uv_on ? 'ON' : 'OFF';
            live('source').textContent = snap.last.source === 'manual' ? 'Manual' : 'Simulated';
        }
        snap.filters.forEach((f) => {
            const stage = root.querySelector(`[data-stage="${f.type}"]`);
            const off = f.type === 'uv_lamp' && snap.last && !snap.last.uv_on;
            stage.dataset.state = f.state;
            stage.classList.toggle('is-off', !!off);
            stage.querySelector('.canister-fill').style.height = f.left_pct + '%';
            stage.querySelector('[data-life]').textContent = f.life;
            stage.querySelector('[data-state-label]').textContent = off ? 'Lamp is OFF' : f.state_label;
        });

        const list = $('alert-list');
        list.replaceChildren(...snap.alerts.map((a) => {
            const li = document.createElement('li');
            const line = document.createElement('span');
            line.className = 'state state-' + a.severity;
            const icon = document.createElement('span');
            icon.className = 'state-icon';
            icon.setAttribute('aria-hidden', 'true');
            icon.textContent = { critical: '✕', warning: '!', info: 'i' }[a.severity];
            const time = document.createElement('time');
            time.textContent = a.time;
            line.append(icon, a.message);
            li.append(line, time);
            return li;
        }));
        if (!snap.alerts.length) {
            const li = document.createElement('li');
            li.className = 'empty';
            li.textContent = 'Nothing needs attention.';
            list.append(li);
        }
        document.querySelectorAll('[data-alert-count]').forEach((el) => {
            el.textContent = snap.alert_count;
            el.hidden = !snap.alert_count;
        });

        ['output', 'input', 'reduction'].forEach((kind) => {
            if (charts[kind]) {
                updateChart(charts[kind], chartConfig(kind));
            } else {
                charts[kind] = makeChart($('chart-' + kind), chartConfig(kind));
            }
        });
    }

    async function send(fields) {
        const common = { purifier: root.dataset.purifier, range: $('range').value };
        const response = fields
            ? await fetch('api.php', { method: 'POST', headers: { 'X-CSRF-Token': csrf }, body: new URLSearchParams({ ...common, ...fields }) })
            : await fetch('api.php?' + new URLSearchParams(common));
        const data = await response.json().catch(() => null);
        if (!data || !data.ok) {
            throw new Error(data ? data.error : 'The server did not answer. Check that Apache and MySQL are running.');
        }
        snap = data;
        render();
        return data;
    }

    /** Requests run one after another, so an old reply never replaces a newer one. */
    function call(fields, before, after) {
        queue = queue.then(async () => {
            if (before) {
                status(before);
            }
            try {
                const data = await send(fields);
                if (after !== undefined) {
                    status(typeof after === 'function' ? after(data) : after);
                }
                return true;
            } catch (error) {
                stop();
                status(error.message);
                return false;
            }
        });
        return queue;
    }

    const analysed = (d) => `Checked ${number(d.result.checked, 0)} new readings, ${d.result.anomalies} unusual. Method: ${d.engine}.`;

    async function tick() {
        if (!running) {
            return;
        }
        await call({ action: 'tick' });
        if (running && (snap.analysis_age_hours === null || snap.analysis_age_hours >= ANALYSE_EVERY_HOURS)) {
            await call({ action: 'analyse' }, 'Running AI analysis…', 'Live. One reading every few seconds.');
        }
        if (running) {
            timer = setTimeout(tick, TICK_MS);
        }
    }

    function stop() {
        running = false;
        clearTimeout(timer);
        $('live').textContent = 'Start live readings';
        $('live').setAttribute('aria-pressed', 'false');
    }

    $('live').addEventListener('click', () => {
        if (running) {
            stop();
            status('Live readings are paused.');
            return;
        }
        running = true;
        $('live').textContent = 'Pause live readings';
        $('live').setAttribute('aria-pressed', 'true');
        status('Live. One reading every few seconds.');
        tick();
    });

    async function slow(button, work) {
        const buttons = root.querySelectorAll('[data-forward], #analyse');
        buttons.forEach((b) => { b.disabled = true; });
        await work();
        buttons.forEach((b) => { b.disabled = false; });
        button.focus();
    }

    root.querySelectorAll('[data-forward]').forEach((b) => b.addEventListener('click', () => slow(b, () => {
        const days = b.dataset.forward;
        return call({ action: 'forward', days }, `Simulating ${b.textContent} and running the AI analysis…`, analysed);
    })));
    $('analyse').addEventListener('click', () => slow($('analyse'), () => call({ action: 'analyse' }, 'Running AI analysis…', analysed)));
    $('range').addEventListener('change', () => call(null));
    $('scenario').addEventListener('change', (e) => call(
        { action: 'scenario', value: e.target.value }, null,
        'Water condition set to "' + e.target.selectedOptions[0].textContent.trim() + '". It applies from the next reading.'
    ));
    $('uv-switch').addEventListener('change', (e) => call(
        { action: 'uv', value: e.target.checked ? '1' : '0' }, null,
        'UV lamp switched ' + (e.target.checked ? 'on' : 'off') + '. It applies from the next reading.'
    ));

    render();
})();

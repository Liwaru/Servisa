import { Chart, LineController, LineElement, PointElement, CategoryScale, LinearScale, Tooltip, Legend } from 'chart.js';

Chart.register(LineController, LineElement, PointElement, CategoryScale, LinearScale, Tooltip, Legend);

export function chartConfig(data) {
    const number = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 });
    const money = new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 2 });
    const format = value => (data.money ? money : number).format(value);
    return {
        type: 'line',
        data: {
            labels: [...data.labels],
            datasets: data.series.map((series, index) => ({ label: series.name, data: [...series.values], borderColor: ['#2165e5', '#e9902c'][index % 2], backgroundColor: ['#2165e5', '#e9902c'][index % 2], borderWidth: 2, pointRadius: data.labels.length > 60 ? 0 : 2, pointHitRadius: 10, tension: 0 })),
        },
        options: {
            responsive: true, maintainAspectRatio: false, animation: false,
            interaction: { mode: 'index', intersect: false },
            plugins: { legend: { position: 'bottom' }, tooltip: { callbacks: { label: context => `${context.dataset.label}: ${format(context.parsed.y)}` } } },
            scales: { x: { grid: { display: false }, ticks: { maxTicksLimit: 6, maxRotation: 0 } }, y: { beginAtZero: true, ticks: { precision: data.money ? 2 : 0, callback: format } } },
        },
    };
}

export function initializeOwnerChart(panel, ChartClass = Chart) {
    if (panel.dataset.chartReady) return null;
    const canvas = panel.querySelector('canvas');
    const holder = panel.querySelector('[data-chart-canvas]');
    const fallback = panel.querySelector('.owner-chart');
    try {
        const data = JSON.parse(panel.querySelector('[data-chart-json]').textContent);
        holder.hidden = false;
        const chart = new ChartClass(canvas, chartConfig(data));
        fallback.hidden = true;
        panel.querySelector('.chart-legend').hidden = true;
        panel.dataset.chartReady = 'true';
        return chart;
    } catch {
        holder.hidden = true;
        return null; // Server SVG and accessible table remain usable if enhancement fails.
    }
}

if (typeof document !== 'undefined') document.querySelectorAll('[data-owner-chart]').forEach(panel => initializeOwnerChart(panel));

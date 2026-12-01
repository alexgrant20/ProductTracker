import Chart from 'chart.js/auto';

window.Chart = Chart;

document.addEventListener('alpine:init', () => {
    Alpine.data('salesChart', () => {
        let chart;
        let observer;
        let dates;

        return {
            init() {
                const element = this.$el;
                const readData = () => {
                    const { dates: days, labels, revenue, profit } = JSON.parse(element.dataset.chart);
                    dates = days;

                    return {
                        labels,
                        datasets: [
                            { type: 'line', label: 'Profit', data: profit, borderColor: '#d97706', backgroundColor: '#d97706', tension: .3, pointRadius: 2 },
                            { type: 'bar', label: 'Revenue', data: revenue, backgroundColor: '#10b981', borderRadius: 4 },
                        ],
                    };
                };

                chart = new Chart(element.querySelector('canvas'), {
                    data: readData(),
                    options: {
                        maintainAspectRatio: false,
                        interaction: { mode: 'index', intersect: false },
                        onClick: (event) => {
                            const bar = chart.getElementsAtEventForMode(event, 'index', { intersect: true }, false)
                                .find(({ datasetIndex }) => chart.data.datasets[datasetIndex].type === 'bar');

                            if (bar) Livewire.navigate('/sales?date=' + dates[bar.index]);
                        },
                        plugins: { tooltip: { callbacks: { label: c => c.dataset.label + ': Rp ' + c.parsed.y.toLocaleString('en-US') } } },
                        scales: { y: { ticks: { callback: v => Math.abs(v) >= 1e6 ? v / 1e6 + 'M' : Math.abs(v) >= 1e3 ? v / 1e3 + 'k' : v } } },
                    },
                });

                observer = new MutationObserver(() => {
                    chart.data = readData();
                    chart.update();
                });
                observer.observe(element, { attributeFilter: ['data-chart'] });
            },

            destroy() {
                observer?.disconnect();
                chart?.destroy();
            },
        };
    });
});

if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register('/sw.js');
}

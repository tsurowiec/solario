import flatpickr from 'flatpickr';
window.flatpickr = flatpickr;

// ApexCharts is ~580 kB, so it gets its own chunk; charts wait for 'apexcharts-ready'.
import('apexcharts').then(({ default: ApexCharts }) => {
    window.ApexCharts = ApexCharts;
    window.dispatchEvent(new CustomEvent('apexcharts-ready'));
});

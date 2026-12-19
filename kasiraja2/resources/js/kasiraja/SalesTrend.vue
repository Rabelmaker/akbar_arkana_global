<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useTheme } from 'vuetify';
import { usePreferences } from './preferences';

interface Chart {
    render(): Promise<void>;
    destroy(): void;
}

type ChartConstructor = new (element: HTMLElement, options: object) => Chart;
const props = defineProps<{ days: { date: string; net_sales_minor: number }[] }>();
const preferences = usePreferences();
const theme = useTheme();
const element = ref<HTMLElement>();
const ready = ref(false);
let chart: Chart | undefined;
let active = true;

function renderChart() {
    const VendorChart = (window as Window & { ApexCharts?: ChartConstructor }).ApexCharts;
    if (!VendorChart || !element.value || !active) return;
    ready.value = false;
    chart?.destroy();
    const dark = theme.global.current.value.dark;
    const colors = theme.global.current.value.colors;
    chart = new VendorChart(element.value, {
        chart: {
            type: 'area', height: 270, width: '100%', toolbar: { show: false }, animations: { enabled: !matchMedia('(prefers-reduced-motion: reduce)').matches, speed: 450 },
            background: 'transparent', foreColor: colors['on-surface'], fontFamily: 'Inter, sans-serif',
        },
        theme: { mode: dark ? 'dark' : 'light' },
        colors: [colors.primary],
        grid: { borderColor: dark ? '#344252' : '#E5E5E5' },
        fill: { type: 'solid', opacity: 0.09 },
        dataLabels: { enabled: false },
        stroke: { curve: 'smooth', width: 2 },
        series: [{ name: preferences.t('Penjualan', 'Sales'), data: props.days.map(day => day.net_sales_minor / 100) }],
        xaxis: { categories: props.days.map(day => day.date.slice(5)) },
        yaxis: { labels: { formatter: (value: number) => new Intl.NumberFormat(preferences.locale, { notation: 'compact' }).format(value) } },
    });
    const current = chart;
    void current.render().then(() => {
        if (active && chart === current) ready.value = true;
    }).catch(() => {
        if (active && chart === current) ready.value = false;
    });
}

onMounted(() => {
    const vendor = document.getElementById('materialize-apexcharts');
    if (vendor) {
        vendor.addEventListener('load', renderChart, { once: true });
        renderChart();
    }
});
watch(() => [theme.global.name.value, preferences.locale, props.days], renderChart, { flush: 'post' });
onBeforeUnmount(() => {
    active = false;
    document.getElementById('materialize-apexcharts')?.removeEventListener('load', renderChart);
    chart?.destroy();
});
</script>

<template>
    <VCard height="100%">
        <VCardTitle class="pt-6 px-6">{{ preferences.t('Tren penjualan bersih', 'Net sales trend') }}</VCardTitle>
        <VCardText>
            <div ref="element" class="sales-preview-chart" role="img" :aria-label="$ui('Grafik penjualan bersih sesuai periode laporan')"></div>
            <p v-if="!ready" class="mb-0 text-body-2">{{$ui("Memuat grafik. Nilai harian tersedia pada rekap di bawah.")}}</p>
        </VCardText>
    </VCard>
</template>


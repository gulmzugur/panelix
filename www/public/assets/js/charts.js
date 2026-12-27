  function pxChartBase() {
    return {
      fontFamily: 'Geist, sans-serif',
      animations: { enabled: false },
      toolbar: { show: false },
      zoom: { enabled: false },
    };
  }

  window.pxArea = function (el, series, colors, opts) {
    if (!window.ApexCharts || !el) return;
    opts = opts || {};
    var isBar = opts.type === 'bar';
    var cfg = {
      chart: Object.assign(pxChartBase(), {
        type: opts.type || 'area',
        height: opts.height || 260,
        stacked: !!opts.stacked,
      }),
      series: series,
      colors: colors || window.PX_CHART_COLORS,
      stroke: {
        width: isBar ? 0 : (opts.strokeWidth || 2.5),
        curve: 'smooth',
        lineCap: 'round',
      },
      fill: {
        type: isBar ? 'solid' : 'gradient',
        gradient: { shade: 'light', opacityFrom: 0.26, opacityTo: 0.02, stops: [0, 70, 100] },
      },
      dataLabels: { enabled: false },
      legend: opts.legend === false ? { show: false } : {
        show: true, position: 'top', horizontalAlign: 'right',
        markers: { size: 4, strokeWidth: 0, shape: 'circle' },
        fontSize: '12px', fontFamily: 'Geist, sans-serif',
        itemMargin: { horizontal: 10 },
      },
      grid: {
        borderColor: 'var(--px-border-soft)',
        strokeDashArray: 4,
        padding: { left: 4, right: 4, top: 0 },
        yaxis: { lines: { show: true } },
        xaxis: { lines: { show: false } },
      },
      xaxis: {
        categories: opts.categories || [],
        axisBorder: { show: false },
        axisTicks: { show: false },
        labels: { style: { colors: 'var(--px-muted-2)', fontSize: '11px' } },
        tooltip: { enabled: false },
      },
      yaxis: {
        labels: {
          style: { colors: 'var(--px-muted-2)', fontSize: '11px' },
          formatter: opts.yFormatter,
        },
      },
      tooltip: { theme: 'light', fillSeriesColor: false },
    };
    // bar modunda markers/plotOptions anahtarlarini hic gonderme
    // (undefined ile overrides etmek Apex'i cökertir)
    if (isBar) cfg.plotOptions = { bar: { borderRadius: 6, borderRadiusApplication: 'end', columnWidth: '52%' } };
    else cfg.markers = { size: 0, strokeWidth: 2, hover: { size: 5, sizeOffset: 0, strokeColors: '#fff' } };
    var chart = new ApexCharts(el, cfg);
    chart.render();
    return chart;
  };

    document.addEventListener('DOMContentLoaded', () => {
      if(!window.pxArea || !window.ApexCharts) return;
      for(const plot of document.querySelectorAll('[data-plot]')) {
        const config=plot.dataset;
        window.pxArea(plot,JSON.parse(config.series),JSON.parse(config.colors),{
          categories:JSON.parse(config.labels),height:Number(config.height),yFormatter:v=>v+config.unit
        });
        plot.parentElement.querySelector('[data-legend]').hidden=true;
      }
    });
  
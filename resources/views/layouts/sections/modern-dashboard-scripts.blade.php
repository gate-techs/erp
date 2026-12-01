<script>
(function () {
    'use strict';

    // 1. Enable staggered entrance animations on dashboard/analytics pages
    document.addEventListener('DOMContentLoaded', function () {
        const wrapper = document.querySelector('.content-wrapper');
        if (!wrapper) return;

        const hasDashboardSignals = wrapper.querySelector(
            '[id*="Chart"], [id*="chart"], .kpi-stat-card, .hr-stat-card, .odoo-kpi-card, .erp-hero-card'
        );
        if (hasDashboardSignals) {
            wrapper.classList.add('erp-dashboard-animate');
        }
    });

    // 2. Global Vuexy-Style ApexCharts Enhancer (smooth curves, self-drawing animations, interactive hover)
    function enhanceApexCharts() {
        const OriginalApexCharts = window.ApexCharts;
        if (!OriginalApexCharts || OriginalApexCharts.__erpModernWrapped) return;

        function isDarkTheme() {
            return document.documentElement.getAttribute('data-bs-theme') === 'dark';
        }

        function getPrimaryColor() {
            const raw = getComputedStyle(document.documentElement).getPropertyValue('--bs-primary').trim() || '#7367f0';
            if (!isDarkTheme()) return raw;

            // Lighten dark primary colors (like #132C50) so charts & sparklines pop in Dark Mode
            const hex = raw.replace('#', '');
            if (/^[0-9a-fA-F]{6}$/.test(hex)) {
                const r = parseInt(hex.substring(0, 2), 16);
                const g = parseInt(hex.substring(2, 4), 16);
                const b = parseInt(hex.substring(4, 6), 16);
                const lum = (0.299 * r + 0.587 * g + 0.114 * b) / 255;
                if (lum < 0.45) {
                    // Blend 35% brand color with 65% bright sky-indigo (#7dd3fc / #818cf8)
                    const nr = Math.round(r * 0.35 + 125 * 0.65);
                    const ng = Math.round(g * 0.35 + 185 * 0.65);
                    const nb = Math.round(b * 0.35 + 252 * 0.65);
                    return '#' + [nr, ng, nb].map(v => v.toString(16).padStart(2, '0')).join('');
                }
            }
            return raw;
        }
        window.erpGetChartPrimaryColor = getPrimaryColor;

        function mergeDeep(target, source) {
            const out = Object.assign({}, target);
            for (const key of Object.keys(source)) {
                if (
                    source[key] &&
                    typeof source[key] === 'object' &&
                    !Array.isArray(source[key]) &&
                    target[key] &&
                    typeof target[key] === 'object' &&
                    !Array.isArray(target[key])
                ) {
                    out[key] = mergeDeep(target[key], source[key]);
                } else if (typeof target[key] === 'undefined') {
                    out[key] = source[key];
                }
            }
            return out;
        }

        function applyVuexyPreset(options) {
            if (!options || typeof options !== 'object') return options;

            const dark = isDarkTheme();
            const primary = getPrimaryColor();
            const isSparkline = options.chart?.sparkline?.enabled === true;
            if (isSparkline) {
                return mergeDeep(options, {
                    chart: {
                        animations: { enabled: true, easing: 'easeinout', speed: 900 }
                    },
                    tooltip: {
                        theme: dark ? 'dark' : 'light',
                        fillSeriesColor: false,
                        fixed: { enabled: false },
                        x: { show: false },
                        marker: { show: false }
                    }
                });
            }

            const chartType = options.chart?.type || 'line';
            const isHorizontalBar = chartType === 'bar' && options.plotOptions?.bar?.horizontal === true;
            const isPieOrDonut = chartType === 'donut' || chartType === 'pie';
            const isRadial = chartType === 'radialBar';

            const vuexyDefaults = {
                chart: {
                    fontFamily: 'inherit',
                    animations: {
                        enabled: true,
                        easing: 'easeinout',
                        speed: 1100,
                        animateGradually: { enabled: true, delay: 140 },
                        dynamicAnimation: { enabled: true, speed: 450 }
                    },
                    dropShadow: isPieOrDonut || isRadial
                        ? { enabled: true, top: 4, left: 0, blur: 12, opacity: dark ? 0.38 : 0.14 }
                        : { enabled: true, top: 6, left: 0, blur: 10, color: primary, opacity: dark ? 0.25 : 0.12 }
                },
                tooltip: {
                    theme: dark ? 'dark' : 'light',
                    fillSeriesColor: false,
                    style: { fontSize: '12.5px', fontFamily: 'inherit' }
                },
                legend: {
                    fontFamily: 'inherit',
                    labels: {
                        colors: dark ? '#cbd5e1' : '#475569'
                    },
                    markers: {
                        radius: 6
                    }
                },
                states: {
                    hover: {
                        filter: { type: 'lighten', value: 0.06 }
                    },
                    active: {
                        filter: { type: 'darken', value: 0.1 }
                    }
                }
            };

            if (chartType === 'bar') {
                vuexyDefaults.plotOptions = {
                    bar: {
                        borderRadius: 9,
                        borderRadiusApplication: 'end'
                    }
                };
                if (!options.fill) {
                    vuexyDefaults.fill = {
                        type: 'gradient',
                        gradient: {
                            shade: dark ? 'dark' : 'light',
                            type: isHorizontalBar ? 'horizontal' : 'vertical',
                            shadeIntensity: 0.25,
                            opacityFrom: 0.96,
                            opacityTo: 0.78,
                            stops: [0, 100]
                        }
                    };
                }
            }

            if (chartType === 'area' || chartType === 'line') {
                vuexyDefaults.stroke = {
                    curve: 'smooth',
                    width: 3,
                    lineCap: 'round'
                };
                vuexyDefaults.markers = {
                    size: 0,
                    strokeWidth: 3,
                    strokeColors: dark ? '#1e293b' : '#ffffff',
                    hover: {
                        size: 7,
                        sizeOffset: 3
                    }
                };
                if (chartType === 'area' && !options.fill) {
                    vuexyDefaults.fill = {
                        type: 'gradient',
                        gradient: {
                            shadeIntensity: 1,
                            opacityFrom: 0.45,
                            opacityTo: 0.03,
                            stops: [0, 92, 100]
                        }
                    };
                }
            }

            if (isPieOrDonut) {
                vuexyDefaults.stroke = {
                    show: true,
                    width: 3,
                    colors: [dark ? '#1e293b' : '#ffffff']
                };
                vuexyDefaults.plotOptions = {
                    pie: {
                        expandOnClick: true,
                        donut: {
                            labels: {
                                name: { color: dark ? '#94a3b8' : '#64748b' },
                                value: { color: dark ? '#f8fafc' : '#0f172a', fontWeight: 700 },
                                total: { color: dark ? '#94a3b8' : '#64748b' }
                            }
                        }
                    }
                };
            }

            if (isRadial) {
                vuexyDefaults.plotOptions = {
                    radialBar: {
                        dataLabels: {
                            name: { color: dark ? '#94a3b8' : '#64748b' },
                            value: { color: dark ? '#f8fafc' : '#0f172a', fontWeight: 700 },
                            total: { color: dark ? '#94a3b8' : '#64748b' }
                        }
                    }
                };
            }

            if (!isPieOrDonut && !isRadial) {
                vuexyDefaults.grid = {
                    borderColor: dark ? 'rgba(255, 255, 255, 0.08)' : 'rgba(15, 23, 42, 0.06)',
                    strokeDashArray: 4,
                    padding: { top: 8, bottom: 0, left: 6, right: 6 }
                };
                vuexyDefaults.xaxis = {
                    axisBorder: { show: false },
                    axisTicks: { show: false },
                    crosshairs: {
                        show: true,
                        width: 1,
                        stroke: { color: primary, width: 1, dashArray: 4 }
                    }
                };
            }

            const merged = mergeDeep(options, vuexyDefaults);

            if (!isPieOrDonut && !isRadial) {
                const labelColor = dark ? '#94a3b8' : '#64748b';
                if (!options.xaxis?.labels?.style?.colors) {
                    merged.xaxis = merged.xaxis || {};
                    merged.xaxis.labels = merged.xaxis.labels || {};
                    merged.xaxis.labels.style = Object.assign({}, merged.xaxis.labels.style || {}, { colors: labelColor });
                }
                if (!options.yaxis?.labels?.style?.colors) {
                    merged.yaxis = merged.yaxis || {};
                    merged.yaxis.labels = merged.yaxis.labels || {};
                    merged.yaxis.labels.style = Object.assign({}, merged.yaxis.labels.style || {}, { colors: labelColor });
                }
            }

            return merged;
        }

        function ModernApexCharts(el, options) {
            const preparedOptions = applyVuexyPreset(options);
            const instance = new OriginalApexCharts(el, preparedOptions);

            const prefersReducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            const isSparkline = preparedOptions?.chart?.sparkline?.enabled === true;

            if (!el || isSparkline || prefersReducedMotion || typeof window.IntersectionObserver === 'undefined') {
                return instance;
            }

            const origRender = instance.render.bind(instance);
            const origUpdateOptions = instance.updateOptions ? instance.updateOptions.bind(instance) : null;
            const origUpdateSeries = instance.updateSeries ? instance.updateSeries.bind(instance) : null;
            const origDestroy = instance.destroy ? instance.destroy.bind(instance) : null;

            let hasRendered = false;
            let renderQueued = false;
            let observer = null;
            let resolveRenderPromise = null;

            // Reserve space so layout doesn't jump while waiting to scroll into view
            const targetHeight = preparedOptions?.chart?.height;
            if (targetHeight && !el.style.minHeight) {
                el.style.minHeight = (typeof targetHeight === 'number' ? targetHeight + 'px' : targetHeight);
            }
            el.classList.add('erp-chart-scroll-pending');

            function triggerDraw() {
                if (hasRendered) return;
                hasRendered = true;
                if (observer) {
                    observer.disconnect();
                    observer = null;
                }
                requestAnimationFrame(function () {
                    el.classList.add('erp-chart-scroll-visible');
                    el.classList.remove('erp-chart-scroll-pending');
                    const p = origRender();
                    if (resolveRenderPromise) {
                        if (p && typeof p.then === 'function') {
                            p.then(resolveRenderPromise, resolveRenderPromise);
                        } else {
                            resolveRenderPromise();
                        }
                    }
                });
            }

            instance.render = function () {
                if (hasRendered) {
                    return origRender();
                }
                if (renderQueued) {
                    return Promise.resolve();
                }
                renderQueued = true;

                return new Promise(function (resolve) {
                    resolveRenderPromise = resolve;

                    const rect = el.getBoundingClientRect();
                    const isVisibleNow =
                        el.offsetParent !== null &&
                        rect.width > 0 &&
                        rect.top < window.innerHeight * 0.96 &&
                        rect.bottom > 0;

                    if (isVisibleNow) {
                        triggerDraw();
                        return;
                    }

                    observer = new IntersectionObserver(
                        function (entries) {
                            for (const entry of entries) {
                                if (entry.isIntersecting && entry.intersectionRatio > 0) {
                                    triggerDraw();
                                    break;
                                }
                            }
                        },
                        { threshold: 0.15, rootMargin: '0px 0px -30px 0px' }
                    );
                    observer.observe(el);
                });
            };

            if (origUpdateOptions) {
                instance.updateOptions = function (newOpts, redrawPaths, animate, updateSyncedCharts) {
                    if (!hasRendered) {
                        Object.assign(preparedOptions, newOpts || {});
                        return Promise.resolve();
                    }
                    return origUpdateOptions(newOpts, redrawPaths, animate, updateSyncedCharts);
                };
            }

            if (origUpdateSeries) {
                instance.updateSeries = function (newSeries, animate) {
                    if (!hasRendered) {
                        preparedOptions.series = newSeries;
                        return Promise.resolve();
                    }
                    return origUpdateSeries(newSeries, animate);
                };
            }

            if (origDestroy) {
                instance.destroy = function () {
                    if (observer) {
                        observer.disconnect();
                        observer = null;
                    }
                    return origDestroy();
                };
            }

            return instance;
        }

        ModernApexCharts.prototype = OriginalApexCharts.prototype;
        Object.setPrototypeOf(ModernApexCharts, OriginalApexCharts);
        ModernApexCharts.__erpModernWrapped = true;
        window.ApexCharts = ModernApexCharts;
    }

    // 3. Helper to build Peak-Highlighted Bar Colors (Image 2 & 3 style)
    window.erpPeakBarColors = function (seriesData, accentColor) {
        const dark = document.documentElement.getAttribute('data-bs-theme') === 'dark';
        const muted = dark ? 'rgba(148, 163, 184, 0.25)' : 'rgba(148, 163, 184, 0.35)';
        const accent = accentColor || getComputedStyle(document.documentElement).getPropertyValue('--bs-primary').trim() || '#7367f0';
        if (!Array.isArray(seriesData) || seriesData.length === 0) return [accent];
        const maxVal = Math.max(...seriesData);
        return seriesData.map(v => (v === maxVal && maxVal > 0 ? accent : muted));
    };

    // 4. Interactive Chart Type Switcher Helper (Area Curve / Peak Bars / Line)
    window.erpAttachChartSwitcher = function (chartInstance, switcherSelector, primaryColor, seriesData) {
        const container = document.querySelector(switcherSelector);
        if (!container || !chartInstance) return;

        const dark = document.documentElement.getAttribute('data-bs-theme') === 'dark';
        const color = primaryColor || getComputedStyle(document.documentElement).getPropertyValue('--bs-primary').trim() || '#7367f0';

        container.querySelectorAll('.erp-chart-tab').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const targetType = this.getAttribute('data-chart-type');
                if (!targetType) return;

                container.querySelectorAll('.erp-chart-tab').forEach(function (b) {
                    b.classList.remove('active');
                });
                this.classList.add('active');

                if (targetType === 'area') {
                    chartInstance.updateOptions({
                        chart: { type: 'area' },
                        colors: [color],
                        plotOptions: { bar: { distributed: false } },
                        stroke: { curve: 'smooth', width: 3, lineCap: 'round' },
                        fill: {
                            type: 'gradient',
                            gradient: { shadeIntensity: 1, opacityFrom: 0.45, opacityTo: 0.03, stops: [0, 92, 100] }
                        },
                        markers: { size: 0, strokeWidth: 3, strokeColors: dark ? '#1e293b' : '#ffffff', hover: { size: 7 } }
                    });
                } else if (targetType === 'line') {
                    chartInstance.updateOptions({
                        chart: { type: 'line' },
                        colors: [color],
                        plotOptions: { bar: { distributed: false } },
                        stroke: { curve: 'smooth', width: 3.5, lineCap: 'round' },
                        fill: { type: 'solid', opacity: 1 },
                        markers: { size: 4, strokeWidth: 2, strokeColors: dark ? '#1e293b' : '#ffffff', hover: { size: 7 } }
                    });
                } else if (targetType === 'bar') {
                    const barColors = Array.isArray(seriesData) && seriesData.length > 0
                        ? window.erpPeakBarColors(seriesData, color)
                        : [color];
                    chartInstance.updateOptions({
                        chart: { type: 'bar' },
                        colors: barColors,
                        stroke: { width: 0 },
                        plotOptions: {
                            bar: {
                                distributed: Array.isArray(seriesData) && seriesData.length > 0,
                                borderRadius: 10,
                                borderRadiusApplication: 'end',
                                columnWidth: '46%'
                            }
                        },
                        fill: { type: 'solid', opacity: 1 },
                        legend: { show: false },
                        markers: { size: 0 }
                    });
                }
            });
        });
    };

    let wrapAttempts = 0;
    function tryEnhanceApexCharts() {
        enhanceApexCharts();
        if (!window.ApexCharts && wrapAttempts < 50) {
            wrapAttempts++;
            setTimeout(tryEnhanceApexCharts, 25);
        }
    }

    tryEnhanceApexCharts();
    document.addEventListener('DOMContentLoaded', enhanceApexCharts);
    window.addEventListener('load', enhanceApexCharts);

    // 5. 3D Isometric Cylinder Matrix Component (Scroll-Animated + Interactive Hover)
    window.erpInitIso3DMatrix = function (opts) {
        const canvas = document.querySelector(opts.canvasSelector);
        const tooltip = document.querySelector(opts.tooltipSelector);
        const gridEl = document.querySelector(opts.gridSelector);
        const switcher = document.querySelector(opts.switcherSelector);
        if (!canvas || !Array.isArray(opts.items) || opts.items.length === 0) return;

        const items = opts.items;
        const maxVal = Math.max(1, ...items.map(i => Number(i.value) || 0));

        // 5-step warm coral-orange intensity palette (matching reference image)
        const ramp = [
            { bodyL: '#ffedd5', bodyR: '#fed7aa', top: '#fff7ed' },
            { bodyL: '#fdba74', bodyR: '#fb923c', top: '#fed7aa' },
            { bodyL: '#fb923c', bodyR: '#f97316', top: '#fdba74' },
            { bodyL: '#f97316', bodyR: '#ea580c', top: '#fb923c' },
            { bodyL: '#ea580c', bodyR: '#c2410c', top: '#f97316' }
        ];

        function getColorLevel(val) {
            const ratio = val / maxVal;
            if (ratio <= 0.15) return ramp[0];
            if (ratio <= 0.35) return ramp[1];
            if (ratio <= 0.6) return ramp[2];
            if (ratio <= 0.82) return ramp[3];
            return ramp[4];
        }

        // Arrange items into a clean isometric grid (cols x rows)
        const cols = Math.min(8, Math.max(4, Math.ceil(Math.sqrt(items.length * 1.8))));
        const rows = Math.ceil(items.length / cols);

        let progress = 0;
        let animStarted = false;
        let hoveredIndex = -1;
        let hitBoxes = [];

        function drawCylinder(ctx, cx, cy, rx, ry, h, colors, isHovered) {
            const topY = cy - h;

            // Floor shadow ellipse
            ctx.save();
            ctx.beginPath();
            ctx.ellipse(cx, cy + 2, rx * 1.12, ry * 1.12, 0, 0, Math.PI * 2);
            ctx.fillStyle = isHovered ? 'rgba(249, 115, 22, 0.22)' : 'rgba(15, 23, 42, 0.08)';
            ctx.fill();
            ctx.restore();

            if (h <= 1.5) {
                ctx.beginPath();
                ctx.ellipse(cx, cy, rx, ry, 0, 0, Math.PI * 2);
                ctx.fillStyle = colors.top;
                ctx.fill();
                return;
            }

            // Cylinder body
            const grad = ctx.createLinearGradient(cx - rx, 0, cx + rx, 0);
            grad.addColorStop(0, colors.bodyL);
            grad.addColorStop(1, colors.bodyR);

            ctx.beginPath();
            ctx.moveTo(cx - rx, topY);
            ctx.lineTo(cx - rx, cy);
            ctx.ellipse(cx, cy, rx, ry, 0, Math.PI, 0, true);
            ctx.lineTo(cx + rx, topY);
            ctx.ellipse(cx, topY, rx, ry, 0, 0, Math.PI, true);
            ctx.closePath();
            ctx.fillStyle = grad;
            ctx.fill();

            // Top cap ellipse
            ctx.beginPath();
            ctx.ellipse(cx, topY, rx, ry, 0, 0, Math.PI * 2);
            ctx.fillStyle = isHovered ? '#ffffff' : colors.top;
            ctx.fill();

            if (isHovered) {
                ctx.strokeStyle = '#ea580c';
                ctx.lineWidth = 1.8;
                ctx.stroke();
            }
        }

        function renderScene() {
            const rect = canvas.getBoundingClientRect();
            const width = rect.width || 600;
            const height = rect.height || 290;
            const dpr = Math.min(window.devicePixelRatio || 1, 2);

            if (canvas.width !== Math.floor(width * dpr) || canvas.height !== Math.floor(height * dpr)) {
                canvas.width = Math.floor(width * dpr);
                canvas.height = Math.floor(height * dpr);
            }

            const ctx = canvas.getContext('2d');
            ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
            ctx.clearRect(0, 0, width, height);

            const dark = document.documentElement.getAttribute('data-bs-theme') === 'dark';
            const stepX = Math.min(48, Math.max(26, (width * 0.62) / Math.max(2, cols + rows)));
            const stepY = stepX * 0.52;
            const rx = Math.max(8, stepX * 0.36);
            const ry = rx * 0.52;
            const maxBarH = Math.min(135, height * 0.46);

            // Compute exact isometric bounds so the entire matrix is centered horizontally & vertically
            let minIsoX = Infinity, maxIsoX = -Infinity, minIsoY = Infinity, maxIsoY = -Infinity;
            for (let idx = 0; idx < items.length; idx++) {
                const r = Math.floor(idx / cols);
                const c = idx % cols;
                const ix = (c - r) * stepX;
                const iy = (c + r) * stepY;
                if (ix < minIsoX) minIsoX = ix;
                if (ix > maxIsoX) maxIsoX = ix;
                if (iy < minIsoY) minIsoY = iy;
                if (iy > maxIsoY) maxIsoY = iy;
            }

            const originX = (width * 0.5) - ((minIsoX + maxIsoX) * 0.5);
            const originY = (height * 0.68) - ((minIsoY + maxIsoY) * 0.5);

            hitBoxes = [];

            // Painter's algorithm: back-to-front (r + c ascending)
            const order = [];
            for (let idx = 0; idx < items.length; idx++) {
                const r = Math.floor(idx / cols);
                const c = idx % cols;
                order.push({ idx, r, c, depth: r + c });
            }
            order.sort((a, b) => a.depth - b.depth);

            for (const cell of order) {
                const item = items[cell.idx];
                const val = Number(item.value) || 0;
                const cx = originX + (cell.c - cell.r) * stepX;
                const cy = originY + (cell.c + cell.r) * stepY;

                // Staggered wave growth
                const waveDelay = (cell.c + cell.r) / Math.max(1, cols + rows);
                const localP = Math.max(0, Math.min(1, (progress - waveDelay * 0.38) / 0.62));
                const eased = 1 - Math.pow(1 - localP, 3);

                // Gentle power curve so smaller values remain clearly visible alongside large totals
                const norm = val > 0 ? Math.pow(val / maxVal, 0.58) : 0;
                const targetH = Math.max(8, norm * maxBarH);
                const h = targetH * eased;
                const colors = getColorLevel(val);
                const isHovered = hoveredIndex === cell.idx;

                drawCylinder(ctx, cx, cy, rx, ry, h, colors, isHovered);

                // Show clean, non-truncated group/axis labels on spaced outer front cells only
                const isFrontBottom = (cell.r === rows - 1) && (cell.c % 2 === 0);
                if (isFrontBottom) {
                    ctx.save();
                    ctx.font = '600 10.5px inherit';
                    ctx.fillStyle = dark ? 'rgba(203, 213, 225, 0.78)' : 'rgba(71, 85, 105, 0.82)';
                    ctx.textAlign = 'center';
                    const fullLbl = String(item.label || '');
                    ctx.fillText(fullLbl, cx, cy + ry + 16);
                    ctx.restore();
                }

                hitBoxes.push({
                    idx: cell.idx,
                    x1: cx - rx - 4,
                    x2: cx + rx + 4,
                    y1: cy - h - ry - 6,
                    y2: cy + ry + 4,
                    cx,
                    topY: cy - h,
                    item
                });
            }
        }

        function startAnimation() {
            if (animStarted) return;
            animStarted = true;
            const prefersReduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            if (prefersReduced) {
                progress = 1;
                renderScene();
                return;
            }
            const start = performance.now();
            const duration = 1150;
            function step(now) {
                progress = Math.min(1, (now - start) / duration);
                renderScene();
                if (progress < 1) {
                    requestAnimationFrame(step);
                }
            }
            requestAnimationFrame(step);
        }

        // Scroll-triggered start
        if (typeof window.IntersectionObserver !== 'undefined') {
            const obs = new IntersectionObserver(
                (entries) => {
                    if (entries.some(e => e.isIntersecting)) {
                        startAnimation();
                        obs.disconnect();
                    }
                },
                { threshold: 0.15 }
            );
            obs.observe(canvas);
        } else {
            startAnimation();
        }

        // Interactive mouse hover
        canvas.addEventListener('mousemove', function (e) {
            const rect = canvas.getBoundingClientRect();
            const mx = e.clientX - rect.left;
            const my = e.clientY - rect.top;

            let found = null;
            for (let i = hitBoxes.length - 1; i >= 0; i--) {
                const b = hitBoxes[i];
                if (mx >= b.x1 && mx <= b.x2 && my >= b.y1 && my <= b.y2) {
                    found = b;
                    break;
                }
            }

            const newIdx = found ? found.idx : -1;
            if (newIdx !== hoveredIndex) {
                hoveredIndex = newIdx;
                renderScene();
            }

            if (found && tooltip) {
                tooltip.innerHTML =
                    '<div class="fw-bold mb-1">' + found.item.label + '</div>' +
                    '<div class="d-flex align-items-center justify-content-between gap-3">' +
                    '<span class="text-muted">' + (found.item.group || '') + '</span>' +
                    '<span class="fw-bold" style="color:#ea580c;">' + Number(found.item.value).toLocaleString() + '</span>' +
                    '</div>';
                tooltip.style.left = found.cx + 'px';
                tooltip.style.top = Math.max(46, found.topY - 6) + 'px';
                tooltip.classList.add('show');
            } else if (tooltip) {
                tooltip.classList.remove('show');
            }
        });

        canvas.addEventListener('mouseleave', function () {
            if (hoveredIndex !== -1) {
                hoveredIndex = -1;
                renderScene();
            }
            if (tooltip) tooltip.classList.remove('show');
        });

        if (typeof window.ResizeObserver !== 'undefined') {
            new ResizeObserver(() => renderScene()).observe(canvas);
        }

        // Populate 2D Dot Grid View (larger, readable cards)
        if (gridEl) {
            gridEl.innerHTML = items.map(item => {
                const c = getColorLevel(Number(item.value) || 0);
                return '<div class="erp-dot-cell">' +
                    '<div class="erp-dot-circle" style="background: linear-gradient(135deg, ' + c.bodyL + ', ' + c.bodyR + ');"></div>' +
                    '<div class="erp-dot-value text-heading">' + Number(item.value).toLocaleString() + '</div>' +
                    '<div class="erp-dot-label text-heading">' + item.label + '</div>' +
                    (item.group ? '<span class="erp-dot-group text-muted">' + item.group + '</span>' : '') +
                    '</div>';
            }).join('');
        }

        // 3D / Grid Switcher
        if (switcher && gridEl) {
            const wrapEl = canvas.closest('.erp-iso-wrap');
            switcher.querySelectorAll('.erp-chart-tab').forEach(btn => {
                btn.addEventListener('click', function () {
                    switcher.querySelectorAll('.erp-chart-tab').forEach(b => b.classList.remove('active'));
                    this.classList.add('active');
                    const mode = this.getAttribute('data-iso-mode');
                    if (mode === 'grid') {
                        if (wrapEl) wrapEl.classList.add('d-none');
                        gridEl.classList.remove('d-none');
                    } else {
                        gridEl.classList.add('d-none');
                        if (wrapEl) wrapEl.classList.remove('d-none');
                        renderScene();
                    }
                });
            });
        }
    };
})();
</script>

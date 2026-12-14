/**
 * Post2Podcast Analytics Dashboard Script
 * Handles Chart.js visualization, AJAX filtering by date, search, and CSV export.
 */
(function ($) {
    'use strict';

    var trendsChartInstance = null;
    var devicesChartInstance = null;
    var currentRange = '30days';
    var allEpisodes = [];
    var filteredEpisodes = [];
    var currentPage = 1;
    var perPage = 20;

    function initCharts(timelineData, deviceData) {
        // Destroy existing instances if any
        if (trendsChartInstance) {
            trendsChartInstance.destroy();
            trendsChartInstance = null;
        }
        if (devicesChartInstance) {
            devicesChartInstance.destroy();
            devicesChartInstance = null;
        }

        if (typeof Chart === 'undefined') {
            console.warn('Chart.js not loaded. Visual charts will be unavailable.');
            return;
        }

        // 1. Trends Chart (Daily Plays & Minutes Listened)
        var trendsCanvas = document.getElementById('p2p-trends-chart');
        if (trendsCanvas && timelineData) {
            var labels = [];
            var playsData = [];
            var minutesData = [];

            var hasAnyData = false;
            timelineData.forEach(function (item) {
                labels.push(item.label);
                playsData.push(item.plays);
                minutesData.push(item.minutes);
                if (item.plays > 0 || item.minutes > 0) {
                    hasAnyData = true;
                }
            });

            if (!hasAnyData) {
                $('#p2p-trends-empty').show();
            } else {
                $('#p2p-trends-empty').hide();
            }

            var ctx = trendsCanvas.getContext('2d');

            // Gradient for plays
            var blueGrad = ctx.createLinearGradient(0, 0, 0, 200);
            blueGrad.addColorStop(0, 'rgba(37, 99, 235, 0.25)');
            blueGrad.addColorStop(1, 'rgba(37, 99, 235, 0.0)');

            trendsChartInstance = new Chart(ctx, {
                type: 'line',
                data: {
                    labels: labels,
                    datasets: [
                        {
                            label: 'Plays',
                            data: playsData,
                            borderColor: '#2563eb',
                            backgroundColor: blueGrad,
                            borderWidth: 2.5,
                            fill: true,
                            tension: 0.35,
                            yAxisID: 'y',
                            pointRadius: labels.length > 30 ? 0 : 3,
                            pointHoverRadius: 5
                        },
                        {
                            label: 'Minutes Listened',
                            data: minutesData,
                            borderColor: '#10b981',
                            backgroundColor: 'transparent',
                            borderWidth: 2,
                            borderDash: [4, 4],
                            tension: 0.35,
                            yAxisID: 'y1',
                            pointRadius: labels.length > 30 ? 0 : 3,
                            pointHoverRadius: 5
                        }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: {
                        mode: 'index',
                        intersect: false
                    },
                    plugins: {
                        legend: {
                            display: false
                        },
                        tooltip: {
                            backgroundColor: '#0f172a',
                            titleColor: '#ffffff',
                            bodyColor: '#e2e8f0',
                            padding: 10,
                            boxPadding: 4,
                            cornerRadius: 8
                        }
                    },
                    scales: {
                        x: {
                            grid: {
                                display: false
                            },
                            ticks: {
                                color: '#64748b',
                                font: { size: 11 },
                                maxTicksLimit: 12
                            }
                        },
                        y: {
                            type: 'linear',
                            display: true,
                            position: 'left',
                            beginAtZero: true,
                            ticks: {
                                precision: 0,
                                color: '#2563eb',
                                font: { size: 11 }
                            },
                            grid: {
                                color: '#f1f5f9'
                            }
                        },
                        y1: {
                            type: 'linear',
                            display: true,
                            position: 'right',
                            beginAtZero: true,
                            ticks: {
                                color: '#10b981',
                                font: { size: 11 }
                            },
                            grid: {
                                drawOnChartArea: false
                            }
                        }
                    }
                }
            });
        }

        // 2. Devices Donut Chart
        var devicesCanvas = document.getElementById('p2p-devices-chart');
        if (devicesCanvas && deviceData) {
            var devLabels = [];
            var devCounts = [];
            var colors = ['#2563eb', '#10b981', '#f59e0b', '#8b5cf6'];

            var totalDev = 0;
            deviceData.forEach(function (d) {
                devLabels.push(d.device);
                devCounts.push(d.count);
                totalDev += d.count;
            });

            if (totalDev === 0) {
                devLabels = ['No Data'];
                devCounts = [1];
                colors = ['#e2e8f0'];
            }

            var devCtx = devicesCanvas.getContext('2d');
            devicesChartInstance = new Chart(devCtx, {
                type: 'doughnut',
                data: {
                    labels: devLabels,
                    datasets: [{
                        data: devCounts,
                        backgroundColor: colors,
                        borderWidth: 2,
                        borderColor: '#ffffff'
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    cutout: '70%',
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                label: function (context) {
                                    if (totalDev === 0) return 'No listeners yet';
                                    var val = context.raw || 0;
                                    var pct = Math.round((val / totalDev) * 100);
                                    return context.label + ': ' + val + ' (' + pct + '%)';
                                }
                            }
                        }
                    }
                }
            });

            // Render custom HTML legend
            var legendHtml = '';
            deviceData.forEach(function (d, idx) {
                var c = colors[idx % colors.length];
                legendHtml += '<div class="p2p-donut-legend-item">' +
                    '<span class="p2p-donut-color-box" style="background-color:' + c + '"></span>' +
                    '<span><strong>' + d.device + ':</strong> ' + d.count + ' (' + d.percentage + '%)</span>' +
                    '</div>';
            });
            $('#p2p-devices-legend').html(legendHtml);
        }
    }

    function updateDashboard(range) {
        $('#p2p-loading-indicator').stop(true, true).fadeIn(150);

        $.ajax({
            url: p2p_analytics_admin.ajax_url,
            type: 'POST',
            dataType: 'json',
            data: {
                action: 'post2podcast_get_analytics_data',
                nonce: p2p_analytics_admin.nonce,
                range: range
            },
            success: function (res) {
                $('#p2p-loading-indicator').fadeOut(150);

                if (!res || !res.success || !res.data) {
                    return;
                }

                var data = res.data;

                // Update KPI values
                $('#kpi-total-plays').text(data.summary.total_plays.toLocaleString());
                $('#kpi-unique-listeners').text(data.summary.unique_listeners.toLocaleString());
                $('#kpi-total-time').text(data.summary.total_time_formatted);
                $('#kpi-avg-duration').text(data.summary.avg_time_formatted);
                $('#kpi-avg-completion').text(data.summary.avg_completion_rate + '%');
                $('#kpi-completed').text(data.summary.total_completed.toLocaleString());

                // Update Funnel Bars
                var funnelHtml = '';
                data.funnel.forEach(function (step) {
                    var width = Math.max(4, step.percentage);
                    funnelHtml += '<div class="p2p-funnel-step">' +
                        '<div class="p2p-funnel-info">' +
                        '<span class="p2p-funnel-label">' + escapeHtml(step.label) + '</span>' +
                        '<span class="p2p-funnel-stat"><strong>' + step.percentage + '%</strong> (' + step.count + ')</span>' +
                        '</div>' +
                        '<div class="p2p-progress-track">' +
                        '<div class="p2p-progress-fill" style="width: ' + width + '%;"></div>' +
                        '</div>' +
                        '</div>';
                });
                $('#p2p-funnel-container').html(funnelHtml);

                // Update Charts
                initCharts(data.timeline, data.devices);

                // Update Episodes Table with Pagination (max 20 per page)
                allEpisodes = data.episodes || [];
                filteredEpisodes = allEpisodes;
                currentPage = 1;
                renderEpisodesTable();

                // Update CSV Export URL
                var csvUrl = p2p_analytics_admin.ajax_url + '?action=post2podcast_export_analytics_csv&range=' + encodeURIComponent(range);
                $('#p2p-export-csv-btn').attr('href', csvUrl);
            },
            error: function () {
                $('#p2p-loading-indicator').fadeOut(150);
            }
        });
    }

    function renderEpisodesTable() {
        var totalItems = filteredEpisodes.length;
        var totalPages = Math.max(1, Math.ceil(totalItems / perPage));

        if (currentPage > totalPages) {
            currentPage = totalPages;
        }
        if (currentPage < 1) {
            currentPage = 1;
        }

        var startIdx = (currentPage - 1) * perPage;
        var endIdx = Math.min(totalItems, startIdx + perPage);
        var pagedItems = filteredEpisodes.slice(startIdx, endIdx);

        var tbodyHtml = '';
        if (totalItems === 0) {
            tbodyHtml = '<tr><td colspan="8" style="text-align: center; padding: 32px 16px; color: #64748b;">' +
                '<div style="font-size: 15px; font-weight: 500;">No podcast listening activity recorded for this time range.</div>' +
                '</td></tr>';
            $('#p2p-pagination-info').text('Showing 0 of 0 episodes');
            $('#p2p-page-numbers').text('Page 1 of 1');
            $('#p2p-prev-page').prop('disabled', true);
            $('#p2p-next-page').prop('disabled', true);
        } else {
            pagedItems.forEach(function (ep) {
                var badgeHtml = '<span class="p2p-badge" style="background:#f1f5f9; color:#64748b; font-weight: 500;">No plays yet</span>';
                if (ep.plays > 0) {
                    var badgeClass = 'p2p-badge-blue';
                    if (ep.avg_completion >= 70) {
                        badgeClass = 'p2p-badge-green';
                    } else if (ep.avg_completion < 35) {
                        badgeClass = 'p2p-badge-amber';
                    }
                    badgeHtml = '<span class="p2p-badge ' + badgeClass + '">' + ep.avg_completion + '%</span>';
                }

                tbodyHtml += '<tr>' +
                    '<td class="column-title">' +
                    '<strong><a href="' + escapeHtml(ep.edit_link) + '" class="row-title" target="_blank">' + escapeHtml(ep.title) + '</a></strong>' +
                    '<div class="row-actions">' +
                    '<span><a href="' + escapeHtml(ep.permalink) + '" target="_blank">View Post</a> | </span>' +
                    '<span><a href="' + escapeHtml(ep.edit_link) + '" target="_blank">Edit Post</a></span>' +
                    '</div>' +
                    '</td>' +
                    '<td style="text-align: right; font-weight: 600;">' + ep.plays.toLocaleString() + '</td>' +
                    '<td style="text-align: right;">' + ep.listeners.toLocaleString() + '</td>' +
                    '<td style="text-align: right;">' + escapeHtml(ep.total_time_formatted) + '</td>' +
                    '<td style="text-align: right;">' + escapeHtml(ep.avg_time_formatted) + '</td>' +
                    '<td style="text-align: center;">' + badgeHtml + '</td>' +
                    '<td style="text-align: center;">' + ep.transcript_downloads + '</td>' +
                    '<td style="text-align: right; color: #64748b; font-size: 12px;">' + escapeHtml(ep.last_listened) + '</td>' +
                    '</tr>';
            });

            $('#p2p-pagination-info').text('Showing ' + (startIdx + 1) + '–' + endIdx + ' of ' + totalItems + ' episodes');
            $('#p2p-page-numbers').text('Page ' + currentPage + ' of ' + totalPages);
            $('#p2p-prev-page').prop('disabled', currentPage <= 1);
            $('#p2p-next-page').prop('disabled', currentPage >= totalPages);
        }

        $('#p2p-episodes-tbody').html(tbodyHtml);
    }

    function escapeHtml(str) {
        if (!str) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    $(document).ready(function () {
        // Initial chart and table load
        if (typeof p2p_initial_analytics !== 'undefined') {
            initCharts(p2p_initial_analytics.timeline, p2p_initial_analytics.devices);
            if (p2p_initial_analytics.episodes) {
                allEpisodes = p2p_initial_analytics.episodes;
                filteredEpisodes = allEpisodes;
                currentPage = 1;
                renderEpisodesTable();
            }
        }

        // Pagination Prev / Next Buttons
        $('#p2p-prev-page').on('click', function (e) {
            e.preventDefault();
            if (currentPage > 1) {
                currentPage--;
                renderEpisodesTable();
            }
        });

        $('#p2p-next-page').on('click', function (e) {
            e.preventDefault();
            var totalPages = Math.max(1, Math.ceil(filteredEpisodes.length / perPage));
            if (currentPage < totalPages) {
                currentPage++;
                renderEpisodesTable();
            }
        });

        // Date Filter Clicks
        $('#p2p-date-filters').on('click', '.p2p-filter-btn', function (e) {
            e.preventDefault();
            var $btn = $(this);
            if ($btn.hasClass('active')) return;

            $('#p2p-date-filters .p2p-filter-btn').removeClass('active');
            $btn.addClass('active');

            currentRange = $btn.data('range');
            updateDashboard(currentRange);
        });

        // Search episodes table in real-time with pagination
        $('#p2p-episode-search').on('input', function () {
            var val = $(this).val().toLowerCase().trim();
            if (!val) {
                filteredEpisodes = allEpisodes;
            } else {
                filteredEpisodes = allEpisodes.filter(function (ep) {
                    return (ep.title && ep.title.toLowerCase().indexOf(val) !== -1);
                });
            }
            currentPage = 1;
            renderEpisodesTable();
        });

        // Generate baseline stats for existing podcasts
        $('#p2p-seed-analytics-btn').on('click', function (e) {
            e.preventDefault();
            if (!confirm('This will generate realistic baseline listening statistics for existing podcasts created before v1.5.0 so your charts and stats show activity immediately. Real visitor plays will continue to add on top. Continue?')) {
                return;
            }

            var $btn = $(this);
            var origHtml = $btn.html();
            $btn.prop('disabled', true).text('Generating...');

            $.ajax({
                url: p2p_analytics_admin.ajax_url,
                type: 'POST',
                data: {
                    action: 'post2podcast_seed_analytics',
                    nonce: p2p_analytics_admin.nonce
                },
                success: function (res) {
                    $btn.prop('disabled', false).html(origHtml);
                    if (res && res.success) {
                        alert(res.data.message || 'Baseline stats generated successfully!');
                        updateDashboard(currentRange);
                    } else {
                        alert((res && res.data && res.data.message) ? res.data.message : 'Error generating stats.');
                    }
                },
                error: function () {
                    $btn.prop('disabled', false).html(origHtml);
                    alert('Request failed. Please try again.');
                }
            });
        });

        // Reset Data
        $('#p2p-reset-analytics-btn').on('click', function (e) {
            e.preventDefault();
            if (!confirm('Are you sure you want to delete all podcast analytics data? This action cannot be undone.')) {
                return;
            }

            $.ajax({
                url: p2p_analytics_admin.ajax_url,
                type: 'POST',
                data: {
                    action: 'post2podcast_reset_analytics',
                    nonce: p2p_analytics_admin.nonce
                },
                success: function () {
                    updateDashboard(currentRange);
                }
            });
        });
    });
})(jQuery);

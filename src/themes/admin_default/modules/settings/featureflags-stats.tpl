{include file='featureflags-style.tpl'}
<div class="d-flex flex-wrap gap-2 align-items-center mb-3">
    <a href="{$BASE_URL}" class="btn btn-secondary btn-sm"><i class="fa-solid fa-arrow-left"></i> {$LANG->getModule('featureflags_back')}</a>
    <a href="{$BASE_URL}&amp;id={$ID}" class="btn btn-outline-secondary btn-sm"><i class="fa-solid fa-pen"></i> {$LANG->getGlobal('edit')}</a>
    {if $FLAG.enabled}
    <span class="badge rounded-pill text-bg-success ms-1"><i class="fa-solid fa-circle fa-2xs"></i> {$LANG->getModule('featureflags_on')}</span>
    {else}
    <span class="badge rounded-pill text-bg-secondary ms-1"><i class="fa-solid fa-pause fa-2xs"></i> {$LANG->getModule('featureflags_off')}</span>
    {/if}
    {if $IS_THEME_FLAG}<span class="small text-primary">{$LANG->getModule('featureflags_theme_badge')}</span>{/if}
</div>

{if not $TRACKING}
<div class="alert alert-warning py-2"><i class="fa-solid fa-triangle-exclamation"></i> {$LANG->getModule('featureflags_stats_off')}</div>
{elseif not $FLAG.enabled}
<div class="alert alert-secondary py-2"><i class="fa-solid fa-circle-info"></i> {$LANG->getModule('featureflags_stats_paused', $OFF_LABEL)}</div>
{/if}

<div class="row g-3 mb-4">
    <div class="col-sm-4">
        <div class="card h-100"><div class="card-body">
            <div class="small text-body-secondary">{$LANG->getModule('featureflags_stats_total')} · {$LANG->getModule('featureflags_stats_today')}</div>
            <div class="ff-kpi">{$TOTAL.today.people|nv_number_format}</div>
            <div class="small text-body-secondary">{$LANG->getModule('featureflags_stats_guests')}: {$TOTAL.today.guests|nv_number_format}</div>
        </div></div>
    </div>
    <div class="col-sm-4">
        <div class="card h-100"><div class="card-body">
            <div class="small text-body-secondary">{$LANG->getModule('featureflags_stats_total')} · {$LANG->getModule('featureflags_stats_7d')}</div>
            <div class="ff-kpi">{$TOTAL.week.people|nv_number_format}</div>
            <div class="small text-body-secondary">{$LANG->getModule('featureflags_stats_guests')}: {$TOTAL.week.guests|nv_number_format}</div>
        </div></div>
    </div>
    <div class="col-sm-4">
        <div class="card h-100"><div class="card-body">
            <div class="small text-body-secondary">{$LANG->getModule('featureflags_stats_total')} · {$LANG->getModule('featureflags_stats_30d')}</div>
            <div class="ff-kpi">{$TOTAL.month.people|nv_number_format}</div>
            <div class="small text-body-secondary">{$LANG->getModule('featureflags_stats_guests')}: {$TOTAL.month.guests|nv_number_format}</div>
        </div></div>
    </div>
</div>

<div class="row g-3 mb-4">
    {foreach from=$ROWS item=v}
    <div class="col-md-6 col-xl-{if $ROWS|count gt 2}4{else}6{/if}">
        <div class="card h-100" style="border-top:4px solid {$v.color}">
            <div class="card-body">
                <div class="d-flex align-items-center gap-2 mb-2">
                    <i class="ff-dot" style="background:{$v.color}"></i>
                    <h5 class="mb-0 flex-grow-1">{$v.label}</h5>
                    {if $FLAG.off_variant eq $v.key}<span class="badge text-bg-light border">{$LANG->getModule('featureflags_variant_default')}</span>{/if}
                </div>
                <div class="d-flex align-items-baseline gap-2">
                    <span class="ff-kpi">{$v.people|nv_number_format}</span>
                    <span class="text-body-secondary">{$LANG->getModule('featureflags_stats_7d')}</span>
                    <span class="ms-auto fs-5 fw-medium" style="color:{$v.color}">{$v.share}%</span>
                </div>
                <div class="ff-bar my-2"><span style="width:{$v.share}%;background:{$v.color}"></span></div>
                <div class="row small text-body-secondary g-0">
                    <div class="col-6">{$LANG->getModule('featureflags_stats_today')}: <strong class="text-body">{$v.today|nv_number_format}</strong></div>
                    <div class="col-6">{$LANG->getModule('featureflags_stats_30d')}: <strong class="text-body">{$v.month|nv_number_format}</strong></div>
                    <div class="col-6">{$LANG->getModule('featureflags_stats_members')}: <strong class="text-body">{$v.members|nv_number_format}</strong></div>
                    <div class="col-6">{$LANG->getModule('featureflags_stats_guests')}: <strong class="text-body">{$v.guests|nv_number_format}</strong></div>
                </div>
            </div>
        </div>
    </div>
    {/foreach}
</div>

<div class="card mb-4">
    <div class="card-header"><h5 class="mb-0">{$LANG->getModule('featureflags_stats_chart')}</h5></div>
    <div class="card-body">
        <div id="ff-chart" style="min-height:320px"></div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header"><h5 class="mb-0">{$LANG->getModule('featureflags_stats_who')}</h5></div>
            <div class="card-body">
                {foreach from=$ROWS item=v}
                {assign var="vt" value=$v.members + $v.guests}
                <div class="mb-3">
                    <div class="d-flex justify-content-between small mb-1"><span><i class="ff-dot" style="background:{$v.color}"></i> {$v.label}</span><span>{$vt|nv_number_format}</span></div>
                    <div class="ff-bar">
                        {if $vt gt 0}
                        <span style="width:{$v.members * 100 / $vt}%;background:{$v.color}" title="{$LANG->getModule('featureflags_stats_members')}: {$v.members}"></span>
                        <span style="width:{$v.guests * 100 / $vt}%;background:{$v.color};opacity:.4" title="{$LANG->getModule('featureflags_stats_guests')}: {$v.guests}"></span>
                        {/if}
                    </div>
                    <div class="d-flex justify-content-between small text-body-secondary mt-1"><span>{$LANG->getModule('featureflags_stats_members')}: {$v.members|nv_number_format}</span><span>{$LANG->getModule('featureflags_stats_guests')}: {$v.guests|nv_number_format}</span></div>
                </div>
                {/foreach}
            </div>
        </div>
    </div>
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header"><h5 class="mb-0">{$LANG->getModule('featureflags_stats_events')}</h5></div>
            <div class="card-body">
                {if empty($EVENTS)}
                <p class="text-body-secondary mb-0">{$LANG->getModule('featureflags_stats_events_empty')}</p>
                {else}
                <p class="small text-body-secondary">{$LANG->getModule('featureflags_stats_events_des')}</p>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr>
                                <th>{$LANG->getModule('featureflags_stats_event')}</th>
                                {foreach from=$ROWS item=v}<th class="text-end"><i class="ff-dot" style="background:{$v.color}"></i> {$v.label}</th>{/foreach}
                            </tr>
                        </thead>
                        <tbody>
                            {foreach from=$EVENTS item=ev}
                            <tr>
                                <td class="font-monospace">{$ev.event}</td>
                                {foreach from=$ev.cells item=cell}
                                <td class="text-end{if not empty($cell.best)} fw-bold{/if}">{$cell.num|nv_number_format} <span class="text-body-secondary small">({$cell.rate}%)</span></td>
                                {/foreach}
                            </tr>
                            {/foreach}
                        </tbody>
                    </table>
                </div>
                {/if}
            </div>
        </div>
    </div>
</div>

<div class="alert alert-light border small">
    <i class="fa-solid fa-circle-info"></i> {$LANG->getModule('featureflags_stats_note')} {$LANG->getModule('featureflags_stats_unique_note')}
</div>

<details class="card mb-4 ff-dev">
    <summary class="card-header"><span class="fw-medium">{$LANG->getModule('featureflags_stats_dev')}</span></summary>
    <div class="card-body">
        <pre class="bg-body-tertiary p-2 rounded mb-0 small"><code>// Gọi khi người dùng làm hành động muốn đo, ví dụ bấm nút đăng ký
nv_feature_track('{$FLAG.flag_key}', 'dang_ky');</code></pre>
    </div>
</details>

<script type="application/json" id="ff-chart-data">{$CHART}</script>
<link rel="stylesheet" href="{$smarty.const.ASSETS_STATIC_URL}/js/apexcharts/apexcharts.css">
<script src="{$smarty.const.ASSETS_STATIC_URL}/js/apexcharts/apexcharts.min.js"></script>
{literal}
<script>
(function () {
    var box = document.getElementById('ff-chart');
    var data = JSON.parse(document.getElementById('ff-chart-data').textContent);
    if (!box || typeof ApexCharts === 'undefined') {
        return;
    }
    var dark = document.documentElement.getAttribute('data-bs-theme') === 'dark';
    new ApexCharts(box, {
        chart: { type: 'area', height: 320, toolbar: { show: false }, zoom: { enabled: false }, fontFamily: 'inherit', background: 'transparent' },
        theme: { mode: dark ? 'dark' : 'light' },
        series: data.series,
        colors: data.colors,
        stroke: { curve: 'smooth', width: 2 },
        fill: { type: 'gradient', gradient: { opacityFrom: 0.25, opacityTo: 0.02 } },
        dataLabels: { enabled: false },
        markers: { size: 0, hover: { size: 4 } },
        xaxis: { categories: data.categories, tickAmount: 10, labels: { rotate: 0 } },
        yaxis: { min: 0, forceNiceScale: true, labels: { formatter: function (v) { return Math.round(v); } } },
        legend: { position: 'top', horizontalAlign: 'left' },
        tooltip: { shared: true, intersect: false },
        grid: { strokeDashArray: 3 }
    }).render();
})();
</script>
{/literal}

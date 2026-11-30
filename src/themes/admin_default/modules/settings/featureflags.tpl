{assign var="FORM_ACTION" value="{$smarty.const.NV_BASE_ADMINURL}index.php?{$smarty.const.NV_LANG_VARIABLE}={$smarty.const.NV_LANG_DATA}&amp;{$smarty.const.NV_NAME_VARIABLE}={$MODULE_NAME}&amp;{$smarty.const.NV_OP_VARIABLE}={$OP}"}
{include file='featureflags-style.tpl'}
<div class="d-flex flex-wrap gap-3 align-items-start justify-content-between mb-4">
    <p class="text-body-secondary mb-0" style="max-width:720px">{$LANG->getModule('featureflags_intro')}</p>
    <a href="{$BASE_URL}&amp;id=0" class="btn btn-primary"><i class="fa-solid fa-plus"></i> {$LANG->getModule('featureflags_add')}</a>
</div>

{if $CONFIG.featureflags_disable_all}
<div class="alert alert-warning"><i class="fa-solid fa-triangle-exclamation"></i> {$LANG->getModule('featureflags_disable_all_des')}</div>
{/if}

{if empty($FLAGS)}
<div class="card mb-4"><div class="card-body p-5 text-center text-body-secondary">{$LANG->getModule('featureflags_empty')}</div></div>
{else}
<div class="row g-3 mb-4" id="ff-list">
    {foreach from=$FLAGS item=flag}
    <div class="col-xl-6" data-flag="{$flag.flag_key}">
        <div class="card h-100 ff-flag-card">
            <div class="card-body">
                <div class="d-flex align-items-start gap-2 mb-2">
                    <div class="flex-grow-1">
                        <h5 class="mb-1"><a href="{$BASE_URL}&amp;id={$flag.id}&amp;stats=1" class="text-decoration-none">{$flag.title|default:$flag.flag_key}</a></h5>
                        <div class="small text-body-secondary">
                            {if $flag.type eq 'theme'}<i class="fa-solid fa-palette"></i>{elseif $flag.type eq 'toggle'}<i class="fa-solid fa-toggle-on"></i>{else}<i class="fa-solid fa-code"></i>{/if}
                            {$LANG->getModule("featureflags_type_{$flag.type}")}
                            {if $flag.is_theme_flag} · <span class="text-primary">{$LANG->getModule('featureflags_theme_badge')}</span>{/if}
                        </div>
                    </div>
                    {if $flag.enabled}
                    <span class="badge rounded-pill text-bg-success"><i class="fa-solid fa-circle fa-2xs"></i> {$LANG->getModule('featureflags_on')}</span>
                    {else}
                    <span class="badge rounded-pill text-bg-secondary"><i class="fa-solid fa-pause fa-2xs"></i> {$LANG->getModule('featureflags_off')}</span>
                    {/if}
                </div>
                {if $flag.description}<p class="small mb-2">{$flag.description|truncate:180}</p>{/if}

                <div class="ff-bar ff-bar-lg my-2">
                    {foreach from=$flag.variant_rows item=v}{if $v.share gt 0}<span style="width:{$v.share}%;background:{$v.color}" title="{$v.label}: {$v.share}%"></span>{/if}{/foreach}
                </div>
                <div class="ff-legend mb-2">
                    {foreach from=$flag.variant_rows item=v}
                    <span><i class="ff-dot" style="background:{$v.color}"></i> {$v.label}{if $flag.people gt 0}: <strong>{$v.people|nv_number_format}</strong> ({$v.share}%){/if}{if $flag.off_variant eq $v.key} <span class="text-body-secondary small">· {$LANG->getModule('featureflags_variant_default')}</span>{/if}</span>
                    {/foreach}
                </div>
                <div class="small text-body-secondary">
                    {if $flag.people gt 0}
                    <i class="fa-solid fa-users"></i> {$LANG->getModule('featureflags_people_7d', $flag.people|nv_number_format)}{if $flag.guests gt 0}, {$LANG->getModule('featureflags_people_7d_guests', $flag.guests|nv_number_format)}{/if}
                    {else}
                    <i class="fa-regular fa-eye-slash"></i> {$LANG->getModule('featureflags_no_data')}
                    {/if}
                </div>
                {if not $flag.enabled}
                <div class="small text-warning-emphasis mt-1"><i class="fa-solid fa-circle-info"></i> {$LANG->getModule('featureflags_paused_note', $flag.off_label)}</div>
                {/if}
                {if $flag.num_rules gt 0 or $flag.num_overrides gt 0}
                <div class="small text-body-secondary mt-1">
                    {if $flag.num_rules gt 0}{$LANG->getModule('featureflags_rules_count', $flag.num_rules)}{/if}{if $flag.num_rules gt 0 and $flag.num_overrides gt 0} · {/if}{if $flag.num_overrides gt 0}{$LANG->getModule('featureflags_overrides_count', $flag.num_overrides)}{/if}
                </div>
                {/if}
            </div>
            <div class="card-footer d-flex flex-wrap gap-2 align-items-center">
                <a href="{$BASE_URL}&amp;id={$flag.id}&amp;stats=1" class="btn btn-sm btn-primary"><i class="fa-solid fa-chart-line"></i> {$LANG->getModule('featureflags_results')}</a>
                <a href="{$BASE_URL}&amp;id={$flag.id}" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-pen"></i> {$LANG->getGlobal('edit')}</a>
                <form method="post" class="ajax-submit d-inline" action="{$FORM_ACTION}">
                    <input type="hidden" name="checkss" value="{$CHECKSS}">
                    <input type="hidden" name="ffaction" value="toggle">
                    <input type="hidden" name="id" value="{$flag.id}">
                    <button type="submit" class="btn btn-sm {if $flag.enabled}btn-outline-warning{else}btn-outline-success{/if}">
                        {if $flag.enabled}<i class="fa-solid fa-pause"></i> {$LANG->getModule('featureflags_toggle_off')}{else}<i class="fa-solid fa-play"></i> {$LANG->getModule('featureflags_toggle_on')}{/if}
                    </button>
                </form>
                <span class="ms-auto small text-body-secondary">{$LANG->getModule('featureflags_edit_time')}: {$flag.edit_time}</span>
            </div>
        </div>
    </div>
    {/foreach}
</div>
{/if}

<details class="card mb-4">
    <summary class="card-header"><span class="fw-medium"><i class="fa-solid fa-gear"></i> {$LANG->getModule('featureflags_advanced')}</span></summary>
    <div class="card-body">
        <div class="row g-4">
            <div class="col-lg-6">
                <form method="post" class="ajax-submit" action="{$FORM_ACTION}" novalidate>
                    <h6 class="fw-medium mb-3">{$LANG->getModule('featureflags_settings')}</h6>
                    <div class="form-check form-switch mb-3">
                        <input type="checkbox" class="form-check-input" role="switch" id="featureflags_tracking" name="featureflags_tracking" value="1"{if $CONFIG.featureflags_tracking} checked="checked"{/if}>
                        <label class="form-check-label" for="featureflags_tracking">{$LANG->getModule('featureflags_tracking')}</label>
                        <div class="form-text">{$LANG->getModule('featureflags_tracking_des')}</div>
                    </div>
                    <div class="form-check form-switch mb-3">
                        <input type="checkbox" class="form-check-input" role="switch" id="featureflags_disable_all" name="featureflags_disable_all" value="1"{if $CONFIG.featureflags_disable_all} checked="checked"{/if}>
                        <label class="form-check-label" for="featureflags_disable_all">{$LANG->getModule('featureflags_disable_all')}</label>
                        <div class="form-text">{$LANG->getModule('featureflags_disable_all_des')}</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="featureflags_cache_ttl">{$LANG->getModule('featureflags_cache_ttl')}</label>
                        <input type="number" min="0" class="form-control" style="max-width:160px" id="featureflags_cache_ttl" name="featureflags_cache_ttl" value="{$CONFIG.featureflags_cache_ttl}">
                        <div class="form-text">{$LANG->getModule('featureflags_cache_ttl_des')}</div>
                    </div>
                    <input type="hidden" name="checkss" value="{$CHECKSS}">
                    <input type="hidden" name="ffaction" value="settings">
                    <button type="submit" class="btn btn-primary">{$LANG->getGlobal('save')}</button>
                </form>
            </div>
            <div class="col-lg-6">
                <form method="post" class="ajax-submit" action="{$FORM_ACTION}" novalidate>
                    <h6 class="fw-medium mb-3">{$LANG->getModule('featureflags_import')}</h6>
                    <p class="mb-2"><a href="{$EXPORT_URL}" class="btn btn-outline-secondary btn-sm"><i class="fa-solid fa-download"></i> {$LANG->getModule('featureflags_export')}</a></p>
                    <textarea class="form-control font-monospace" name="import_json" rows="6" spellcheck="false" aria-label="{$LANG->getModule('featureflags_import')}"></textarea>
                    <div class="invalid-feedback"></div>
                    <div class="form-text mb-2">{$LANG->getModule('featureflags_import_des')}</div>
                    <input type="hidden" name="checkss" value="{$CHECKSS}">
                    <input type="hidden" name="ffaction" value="import">
                    <button type="submit" class="btn btn-primary">{$LANG->getModule('featureflags_import')}</button>
                </form>
            </div>
        </div>
    </div>
</details>

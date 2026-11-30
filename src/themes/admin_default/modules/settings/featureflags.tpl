{assign var="FORM_ACTION" value="{$smarty.const.NV_BASE_ADMINURL}index.php?{$smarty.const.NV_LANG_VARIABLE}={$smarty.const.NV_LANG_DATA}&amp;{$smarty.const.NV_NAME_VARIABLE}={$MODULE_NAME}&amp;{$smarty.const.NV_OP_VARIABLE}={$OP}"}
<div class="card mb-4">
    <div class="card-header d-flex flex-wrap gap-2 align-items-center justify-content-between">
        <h5 class="mb-0">{$LANG->getModule('featureflags_list')}</h5>
        <div class="d-flex gap-2">
            <a href="{$EXPORT_URL}" class="btn btn-secondary btn-sm"><i class="fa-solid fa-file-export"></i> {$LANG->getModule('featureflags_export')}</a>
            <a href="{$BASE_URL}&amp;id=0" class="btn btn-primary btn-sm"><i class="fa-solid fa-plus"></i> {$LANG->getModule('featureflags_add')}</a>
        </div>
    </div>
    <div class="card-body p-0">
        {if empty($FLAGS)}
        <div class="p-4 text-center text-muted">{$LANG->getModule('featureflags_empty')}</div>
        {else}
        <div class="table-responsive">
            <table class="table table-striped align-middle mb-0" id="ff-list">
                <thead>
                    <tr>
                        <th>{$LANG->getModule('featureflags_key')}</th>
                        <th>{$LANG->getModule('featureflags_title')}</th>
                        <th class="text-center">{$LANG->getModule('featureflags_status')}</th>
                        <th class="text-center">{$LANG->getModule('featureflags_rules_count')}</th>
                        <th class="text-center">{$LANG->getModule('featureflags_overrides_count')}</th>
                        <th>{$LANG->getModule('featureflags_edit_time')}</th>
                        <th class="text-end"></th>
                    </tr>
                </thead>
                <tbody>
                    {foreach from=$FLAGS item=flag}
                    <tr data-flag="{$flag.flag_key}">
                        <td><a href="{$BASE_URL}&amp;id={$flag.id}" class="font-monospace">{$flag.flag_key}</a></td>
                        <td>{$flag.title}</td>
                        <td class="text-center">
                            {if $flag.enabled}<span class="badge text-bg-success">{$LANG->getModule('featureflags_on')}</span>{else}<span class="badge text-bg-secondary">{$LANG->getModule('featureflags_off')}</span>{/if}
                        </td>
                        <td class="text-center">{$flag.num_rules}</td>
                        <td class="text-center">{$flag.num_overrides}</td>
                        <td class="text-nowrap">{$flag.edit_time}</td>
                        <td class="text-end text-nowrap">
                            <form method="post" class="ajax-submit d-inline" action="{$FORM_ACTION}">
                                <input type="hidden" name="checkss" value="{$CHECKSS}">
                                <input type="hidden" name="ffaction" value="toggle">
                                <input type="hidden" name="id" value="{$flag.id}">
                                <button type="submit" class="btn btn-sm {if $flag.enabled}btn-outline-danger{else}btn-outline-success{/if}">
                                    <i class="fa-solid fa-power-off"></i> {if $flag.enabled}{$LANG->getModule('featureflags_toggle_off')}{else}{$LANG->getModule('featureflags_toggle_on')}{/if}
                                </button>
                            </form>
                            <a href="{$BASE_URL}&amp;id={$flag.id}" class="btn btn-sm btn-secondary"><i class="fa-solid fa-pen"></i> {$LANG->getGlobal('edit')}</a>
                        </td>
                    </tr>
                    {/foreach}
                </tbody>
            </table>
        </div>
        {/if}
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-6">
        <form method="post" class="ajax-submit card h-100" action="{$FORM_ACTION}" novalidate>
            <div class="card-header"><h5 class="mb-0">{$LANG->getModule('featureflags_settings')}</h5></div>
            <div class="card-body">
                <div class="form-check form-switch mb-3">
                    <input type="checkbox" class="form-check-input" role="switch" id="featureflags_disable_all" name="featureflags_disable_all" value="1"{if $CONFIG.featureflags_disable_all} checked="checked"{/if}>
                    <label class="form-check-label" for="featureflags_disable_all">{$LANG->getModule('featureflags_disable_all')}</label>
                    <div class="form-text">{$LANG->getModule('featureflags_disable_all_des')}</div>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="featureflags_theme_flag">{$LANG->getModule('featureflags_theme_flag')}</label>
                    <select class="form-select" id="featureflags_theme_flag" name="featureflags_theme_flag">
                        <option value="">{$LANG->getModule('featureflags_none')}</option>
                        {foreach from=$FLAGS item=flag}
                        <option value="{$flag.flag_key}"{if $flag.flag_key eq $CONFIG.featureflags_theme_flag} selected="selected"{/if}>{$flag.flag_key}</option>
                        {/foreach}
                    </select>
                    <div class="invalid-feedback"></div>
                    <div class="form-text">{$LANG->getModule('featureflags_theme_flag_des')}</div>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="featureflags_cache_ttl">{$LANG->getModule('featureflags_cache_ttl')}</label>
                    <input type="number" min="0" class="form-control" id="featureflags_cache_ttl" name="featureflags_cache_ttl" value="{$CONFIG.featureflags_cache_ttl}">
                    <div class="form-text">{$LANG->getModule('featureflags_cache_ttl_des')}</div>
                </div>
            </div>
            <div class="card-footer border-top text-center">
                <input type="hidden" name="checkss" value="{$CHECKSS}">
                <input type="hidden" name="ffaction" value="settings">
                <button type="submit" class="btn btn-primary">{$LANG->getGlobal('save')}</button>
            </div>
        </form>
    </div>
    <div class="col-lg-6">
        <form method="post" class="ajax-submit card h-100" action="{$FORM_ACTION}" novalidate>
            <div class="card-header"><h5 class="mb-0">{$LANG->getModule('featureflags_import')}</h5></div>
            <div class="card-body">
                <textarea class="form-control font-monospace" name="import_json" rows="9" spellcheck="false" placeholder="{literal}{&quot;version&quot;: 1, &quot;flags&quot;: [...]}{/literal}"></textarea>
                <div class="invalid-feedback"></div>
                <div class="form-text">{$LANG->getModule('featureflags_import_des')}</div>
            </div>
            <div class="card-footer border-top text-center">
                <input type="hidden" name="checkss" value="{$CHECKSS}">
                <input type="hidden" name="ffaction" value="import">
                <button type="submit" class="btn btn-primary">{$LANG->getModule('featureflags_import')}</button>
            </div>
        </form>
    </div>
</div>

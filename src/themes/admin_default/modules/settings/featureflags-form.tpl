{assign var="FORM_ACTION" value="{$smarty.const.NV_BASE_ADMINURL}index.php?{$smarty.const.NV_LANG_VARIABLE}={$smarty.const.NV_LANG_DATA}&amp;{$smarty.const.NV_NAME_VARIABLE}={$MODULE_NAME}&amp;{$smarty.const.NV_OP_VARIABLE}={$OP}"}
{include file='featureflags-style.tpl'}
<div class="d-flex flex-wrap gap-2 mb-3">
    <a href="{$BASE_URL}" class="btn btn-secondary btn-sm"><i class="fa-solid fa-arrow-left"></i> {$LANG->getModule('featureflags_back')}</a>
    {if $ID gt 0}
    <a href="{$BASE_URL}&amp;id={$ID}&amp;stats=1" class="btn btn-outline-primary btn-sm"><i class="fa-solid fa-chart-line"></i> {$LANG->getModule('featureflags_results')}</a>
    {/if}
</div>
<script type="application/json" id="ff-data">{$FFDATA}</script>
<form method="post" class="ajax-submit ff-page" action="{$FORM_ACTION}" novalidate id="ff-form">
    <div class="card mb-4">
        <div class="card-header"><h5 class="mb-0"><span class="ff-step">1</span> {$LANG->getModule('featureflags_info')}</h5></div>
        <div class="card-body">
            <div class="mb-3">
                <label class="form-label fw-medium" for="title">{$LANG->getModule('featureflags_title')} <span class="text-danger">*</span></label>
                <input type="text" class="form-control" id="title" name="title" value="{$FORM.title}" maxlength="250" placeholder="{$LANG->getModule('featureflags_title_ph')}">
                <div class="invalid-feedback"></div>
            </div>
            <div>
                <label class="form-label fw-medium" for="description">{$LANG->getModule('featureflags_description')}</label>
                <textarea class="form-control" id="description" name="description" rows="2" placeholder="{$LANG->getModule('featureflags_description_ph')}">{$FORM.description}</textarea>
            </div>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-header"><h5 class="mb-0"><span class="ff-step">2</span> {$LANG->getModule('featureflags_type')}</h5></div>
        <div class="card-body">
            <div class="row g-3">
                {foreach from=['theme' => 'fa-palette', 'toggle' => 'fa-toggle-on', 'advanced' => 'fa-code'] key=type item=icon}
                <div class="col-md-4">
                    <label class="ff-type-card d-block h-100 border rounded p-3">
                        <input type="radio" class="form-check-input me-1" name="ff_type" value="{$type}">
                        <i class="fa-solid {$icon} text-primary"></i>
                        <span class="fw-medium">{$LANG->getModule("featureflags_type_{$type}")}</span>
                        <span class="d-block small text-body-secondary mt-1">{$LANG->getModule("featureflags_type_{$type}_des")}</span>
                    </label>
                </div>
                {/foreach}
            </div>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-header"><h5 class="mb-0"><span class="ff-step">3</span> {$LANG->getModule('featureflags_variants')}</h5></div>
        <div class="card-body">
            <p class="text-body-secondary">{$LANG->getModule('featureflags_variants_des')}</p>
            <div id="ff-variants"></div>
            <div class="alert alert-warning py-2 small d-none" id="ff-theme-missing">{$LANG->getModule('featureflags_theme_missing')}</div>
            <button type="button" class="btn btn-outline-primary btn-sm" id="ff-variant-add"><i class="fa-solid fa-plus"></i> {$LANG->getModule('featureflags_variant_add')}</button>
            <div class="form-text mt-2">{$LANG->getModule('featureflags_variant_default_des')}</div>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-header"><h5 class="mb-0"><span class="ff-step">4</span> {$LANG->getModule('featureflags_who')}</h5></div>
        <div class="card-body">
            <p class="text-body-secondary"><i class="fa-solid fa-circle-info"></i> {$LANG->getModule('featureflags_who_des')}</p>
            <h6 class="fw-medium">{$LANG->getModule('featureflags_segments')}</h6>
            <p class="small text-body-secondary">{$LANG->getModule('featureflags_segments_des')}</p>
            <div id="ff-rules"></div>
            <button type="button" class="btn btn-outline-primary btn-sm mb-4" id="ff-rule-add"><i class="fa-solid fa-plus"></i> {$LANG->getModule('featureflags_segment_add')}</button>
            <div class="border rounded p-3 bg-body-tertiary">
                <h6 class="fw-medium mb-1">{$LANG->getModule('featureflags_everyone')}</h6>
                <p class="small text-body-secondary mb-2">{$LANG->getModule('featureflags_everyone_des')}</p>
                <div id="ff-split-default"></div>
            </div>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-header"><h5 class="mb-0"><span class="ff-step">5</span> {$LANG->getModule('featureflags_run')}</h5></div>
        <div class="card-body">
            <div class="form-check form-switch mb-3">
                <input type="checkbox" class="form-check-input" role="switch" id="enabled" name="enabled" value="1"{if $FORM.enabled} checked="checked"{/if}>
                <label class="form-check-label fw-medium" for="enabled">{$LANG->getModule('featureflags_enabled')}</label>
                <div class="form-text">{$LANG->getModule('featureflags_enabled_des')}</div>
            </div>
            <div class="form-check" id="ff-use-theme-box">
                <input type="checkbox" class="form-check-input" id="use_theme" name="use_theme" value="1"{if $USE_THEME} checked="checked"{/if}>
                <label class="form-check-label fw-medium" for="use_theme">{$LANG->getModule('featureflags_use_theme')}</label>
                <div class="form-text">{$LANG->getModule('featureflags_use_theme_des')}</div>
            </div>
        </div>
    </div>

    <details class="card mb-4 ff-dev">
        <summary class="card-header"><span class="fw-medium">{$LANG->getModule('featureflags_dev')}</span></summary>
        <div class="card-body">
            <div class="mb-3">
                <label class="form-label" for="flag_key">{$LANG->getModule('featureflags_key')}</label>
                <input type="text" class="form-control font-monospace" id="flag_key" name="flag_key" value="{$FORM.flag_key}" maxlength="100">
                <div class="invalid-feedback"></div>
                <div class="form-text">{$LANG->getModule('featureflags_key_des')}</div>
            </div>
            <div class="form-check form-switch mb-3">
                <input type="checkbox" class="form-check-input" role="switch" id="bots_off" name="bots_off" value="1"{if $FORM.bots_off} checked="checked"{/if}>
                <label class="form-check-label" for="bots_off">{$LANG->getModule('featureflags_bots_off')}</label>
            </div>
            <div class="small fw-medium mb-1">{$LANG->getModule('featureflags_usage')}</div>
            <pre class="bg-body-tertiary p-2 rounded mb-0 small"><code>if (nv_feature_enabled('<span class="ff-key-preview">{$FORM.flag_key|default:'...'}</span>')) { ... }
$variant = nv_feature_variant('<span class="ff-key-preview">{$FORM.flag_key|default:'...'}</span>');
$data = nv_feature_payload('<span class="ff-key-preview">{$FORM.flag_key|default:'...'}</span>', []);
nv_feature_track('<span class="ff-key-preview">{$FORM.flag_key|default:'...'}</span>', 'dang_ky');</code></pre>
        </div>
    </details>

    <div class="ff-hidden">
        <input type="hidden" name="variants" value="">
        <input type="hidden" name="off_variant" value="">
        <input type="hidden" name="default_rollout" value="">
        <input type="hidden" name="rules" value="">
        <input type="hidden" name="checkss" value="{$CHECKSS}">
        <input type="hidden" name="ffaction" value="save">
        <input type="hidden" name="id" value="{$ID}">
    </div>
    <div class="text-center mb-4">
        <button type="submit" class="btn btn-primary btn-lg px-5"><i class="fa-solid fa-floppy-disk"></i> {$LANG->getGlobal('save')}</button>
    </div>
</form>

{if $ID gt 0}
<div class="card mb-4">
    <div class="card-header"><h5 class="mb-0">{$LANG->getModule('featureflags_overrides')}</h5></div>
    <div class="card-body">
        <p class="text-body-secondary">{$LANG->getModule('featureflags_overrides_des')}</p>
        <form method="post" class="ajax-submit row g-2 align-items-start mb-3" action="{$FORM_ACTION}" novalidate>
            <div class="col-sm-3">
                <select class="form-select" name="subject_type" aria-label="{$LANG->getModule('featureflags_subject_type')}">
                    <option value="user">{$LANG->getModule('featureflags_subject_user')}</option>
                    <option value="session">{$LANG->getModule('featureflags_subject_session')}</option>
                </select>
            </div>
            <div class="col-sm-4">
                <input type="text" class="form-control" name="subject" placeholder="{$LANG->getModule('featureflags_subject')}" aria-label="{$LANG->getModule('featureflags_subject')}">
                <div class="invalid-feedback"></div>
                <div class="form-text">{$LANG->getModule('featureflags_subject_des')}</div>
            </div>
            <div class="col-sm-3">
                <select class="form-select" name="variant" aria-label="{$LANG->getModule('featureflags_variant')}">
                    {foreach from=$VARIANT_LABELS key=vkey item=vlabel}
                    <option value="{$vkey}">{$LANG->getModule('featureflags_variant')}: {$vlabel}</option>
                    {/foreach}
                </select>
                <div class="invalid-feedback"></div>
            </div>
            <div class="col-sm-2">
                <input type="hidden" name="checkss" value="{$CHECKSS}">
                <input type="hidden" name="ffaction" value="add_override">
                <input type="hidden" name="id" value="{$ID}">
                <button type="submit" class="btn btn-primary w-100">{$LANG->getModule('featureflags_add_override')}</button>
            </div>
        </form>
        {if empty($OVERRIDES)}
        <div class="text-body-secondary small">{$LANG->getModule('featureflags_overrides_empty')}</div>
        {else}
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0" id="ff-overrides">
                <thead>
                    <tr>
                        <th>{$LANG->getModule('featureflags_subject_type')}</th>
                        <th>{$LANG->getModule('featureflags_variant')}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    {foreach from=$OVERRIDES item=row}
                    <tr>
                        <td>
                            {if $row.subject_type eq 'user'}<i class="fa-solid fa-user text-body-secondary"></i> {$row.note|default:$row.subject_id}{else}<i class="fa-solid fa-globe text-body-secondary"></i> {$LANG->getModule('featureflags_subject_session')} <span class="font-monospace small">{$row.subject_id}</span>{/if}
                        </td>
                        <td><span class="badge text-bg-info">{$row.label}</span></td>
                        <td class="text-end">
                            <form method="post" class="ajax-submit d-inline" action="{$FORM_ACTION}">
                                <input type="hidden" name="checkss" value="{$CHECKSS}">
                                <input type="hidden" name="ffaction" value="del_override">
                                <input type="hidden" name="id" value="{$ID}">
                                <input type="hidden" name="oid" value="{$row.id}">
                                <button type="submit" class="btn btn-sm btn-outline-danger" aria-label="{$LANG->getGlobal('delete')}"><i class="fa-solid fa-trash"></i></button>
                            </form>
                        </td>
                    </tr>
                    {/foreach}
                </tbody>
            </table>
        </div>
        {/if}
    </div>
</div>

<details class="card mb-4">
    <summary class="card-header"><span class="fw-medium">{$LANG->getModule('featureflags_audit')}</span></summary>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-sm table-striped mb-0">
                <thead>
                    <tr>
                        <th>{$LANG->getModule('featureflags_time')}</th>
                        <th>{$LANG->getModule('featureflags_action')}</th>
                        <th>{$LANG->getModule('featureflags_by')}</th>
                    </tr>
                </thead>
                <tbody>
                    {foreach from=$AUDITS item=row}
                    <tr>
                        <td class="text-nowrap">{$row.time}</td>
                        <td>{$row.action_text}</td>
                        <td>{$row.username}</td>
                    </tr>
                    {/foreach}
                </tbody>
            </table>
        </div>
    </div>
</details>

<form method="post" class="ajax-submit text-center mb-4" action="{$FORM_ACTION}" data-ff-confirm="{$LANG->getModule('featureflags_delete_confirm')}">
    <input type="hidden" name="checkss" value="{$CHECKSS}">
    <input type="hidden" name="ffaction" value="delete">
    <input type="hidden" name="id" value="{$ID}">
    <button type="submit" class="btn btn-outline-danger"><i class="fa-solid fa-trash"></i> {$LANG->getModule('featureflags_delete')}</button>
</form>
{/if}
<script>
document.addEventListener('submit', function (e) {
    var form = e.target;
    if (form && form.dataset && form.dataset.ffConfirm && !window.confirm(form.dataset.ffConfirm)) {
        e.preventDefault();
        e.stopImmediatePropagation();
    }
}, true);
</script>
<script src="{$smarty.const.NV_STATIC_URL}themes/admin_default/js/featureflags.js"></script>

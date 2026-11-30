{assign var="FORM_ACTION" value="{$smarty.const.NV_BASE_ADMINURL}index.php?{$smarty.const.NV_LANG_VARIABLE}={$smarty.const.NV_LANG_DATA}&amp;{$smarty.const.NV_NAME_VARIABLE}={$MODULE_NAME}&amp;{$smarty.const.NV_OP_VARIABLE}={$OP}"}
<div class="mb-3">
    <a href="{$BASE_URL}" class="btn btn-secondary btn-sm"><i class="fa-solid fa-arrow-left"></i> {$LANG->getModule('featureflags_back')}</a>
</div>
<form method="post" class="ajax-submit card mb-4" action="{$FORM_ACTION}" novalidate id="ff-form">
    <div class="card-body pt-4">
        <div class="row mb-3">
            <label class="col-sm-3 col-form-label text-sm-end" for="flag_key">{$LANG->getModule('featureflags_key')} <span class="text-danger">*</span></label>
            <div class="col-sm-8 col-lg-6">
                <input type="text" class="form-control font-monospace" id="flag_key" name="flag_key" value="{$FORM.flag_key}" maxlength="100">
                <div class="invalid-feedback"></div>
                <div class="form-text">{$LANG->getModule('featureflags_key_des')}</div>
            </div>
        </div>
        <div class="row mb-3">
            <label class="col-sm-3 col-form-label text-sm-end" for="title">{$LANG->getModule('featureflags_title')}</label>
            <div class="col-sm-8 col-lg-6">
                <input type="text" class="form-control" id="title" name="title" value="{$FORM.title}" maxlength="250">
            </div>
        </div>
        <div class="row mb-3">
            <label class="col-sm-3 col-form-label text-sm-end" for="description">{$LANG->getModule('featureflags_description')}</label>
            <div class="col-sm-8 col-lg-6">
                <textarea class="form-control" id="description" name="description" rows="2">{$FORM.description}</textarea>
            </div>
        </div>
        <div class="row mb-3">
            <div class="col-sm-8 col-lg-6 offset-sm-3">
                <div class="form-check form-switch">
                    <input type="checkbox" class="form-check-input" role="switch" id="enabled" name="enabled" value="1"{if $FORM.enabled} checked="checked"{/if}>
                    <label class="form-check-label" for="enabled">{$LANG->getModule('featureflags_enabled')}</label>
                    <div class="form-text">{$LANG->getModule('featureflags_enabled_des')}</div>
                </div>
                <div class="form-check form-switch">
                    <input type="checkbox" class="form-check-input" role="switch" id="bots_off" name="bots_off" value="1"{if $FORM.bots_off} checked="checked"{/if}>
                    <label class="form-check-label" for="bots_off">{$LANG->getModule('featureflags_bots_off')}</label>
                </div>
            </div>
        </div>
        <div class="row mb-3">
            <label class="col-sm-3 col-form-label text-sm-end" for="variants">{$LANG->getModule('featureflags_variants')} <span class="text-danger">*</span></label>
            <div class="col-sm-8 col-lg-6">
                <textarea class="form-control font-monospace" id="variants" name="variants" rows="5" spellcheck="false">{$FORM.variants}</textarea>
                <div class="invalid-feedback"></div>
                <div class="form-text">{$LANG->getModule('featureflags_variants_des')}</div>
            </div>
        </div>
        <div class="row mb-3">
            <label class="col-sm-3 col-form-label text-sm-end" for="off_variant">{$LANG->getModule('featureflags_off_variant')} <span class="text-danger">*</span></label>
            <div class="col-sm-8 col-lg-6">
                <input type="text" class="form-control font-monospace" id="off_variant" name="off_variant" value="{$FORM.off_variant}" maxlength="50">
                <div class="invalid-feedback"></div>
                <div class="form-text">{$LANG->getModule('featureflags_off_variant_des')}</div>
            </div>
        </div>
        <div class="row mb-3">
            <label class="col-sm-3 col-form-label text-sm-end" for="default_rollout">{$LANG->getModule('featureflags_default_rollout')}</label>
            <div class="col-sm-8 col-lg-6">
                <textarea class="form-control font-monospace" id="default_rollout" name="default_rollout" rows="4" spellcheck="false">{$FORM.default_rollout}</textarea>
                <div class="invalid-feedback"></div>
                <div class="form-text">{$LANG->getModule('featureflags_default_rollout_des')}</div>
            </div>
        </div>
        <div class="row mb-3">
            <label class="col-sm-3 col-form-label text-sm-end" for="rules">{$LANG->getModule('featureflags_rules')}</label>
            <div class="col-sm-8 col-lg-6">
                <textarea class="form-control font-monospace" id="rules" name="rules" rows="8" spellcheck="false">{$FORM.rules}</textarea>
                <div class="invalid-feedback"></div>
                <div class="form-text">{$LANG->getModule('featureflags_rules_des', $OPS)}</div>
            </div>
        </div>
        {if $ID gt 0}
        <div class="row mb-3">
            <label class="col-sm-3 col-form-label text-sm-end">{$LANG->getModule('featureflags_usage')}</label>
            <div class="col-sm-8 col-lg-6">
                <pre class="bg-body-tertiary p-2 rounded mb-0"><code>if (nv_feature_enabled('{$FORM.flag_key}')) { ... }
$variant = nv_feature_variant('{$FORM.flag_key}');
$payload = nv_feature_payload('{$FORM.flag_key}', []);</code></pre>
            </div>
        </div>
        {/if}
    </div>
    <div class="card-footer border-top text-center">
        <input type="hidden" name="checkss" value="{$CHECKSS}">
        <input type="hidden" name="ffaction" value="save">
        <input type="hidden" name="id" value="{$ID}">
        <button type="submit" class="btn btn-primary">{$LANG->getGlobal('save')}</button>
    </div>
</form>

{if $ID gt 0}
<div class="card mb-4">
    <div class="card-header"><h5 class="mb-0">{$LANG->getModule('featureflags_overrides')}</h5></div>
    <div class="card-body">
        <p class="text-muted">{$LANG->getModule('featureflags_overrides_des')}</p>
        <form method="post" class="ajax-submit row g-2 align-items-start mb-3" action="{$FORM_ACTION}" novalidate>
            <div class="col-sm-3">
                <select class="form-select" name="subject_type" aria-label="{$LANG->getModule('featureflags_subject_type')}">
                    <option value="user">{$LANG->getModule('featureflags_subject_user')}</option>
                    <option value="session">{$LANG->getModule('featureflags_subject_session')}</option>
                </select>
            </div>
            <div class="col-sm-4">
                <input type="text" class="form-control" name="subject" placeholder="{$LANG->getModule('featureflags_subject')}">
                <div class="invalid-feedback"></div>
                <div class="form-text">{$LANG->getModule('featureflags_subject_des')}</div>
            </div>
            <div class="col-sm-3">
                <select class="form-select" name="variant" aria-label="{$LANG->getModule('featureflags_variant')}">
                    {foreach from=$VARIANTS item=variant}
                    <option value="{$variant}">{$variant}</option>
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
        {if not empty($OVERRIDES)}
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0" id="ff-overrides">
                <thead>
                    <tr>
                        <th>{$LANG->getModule('featureflags_subject_type')}</th>
                        <th>{$LANG->getModule('featureflags_subject')}</th>
                        <th>{$LANG->getModule('featureflags_variant')}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    {foreach from=$OVERRIDES item=row}
                    <tr>
                        <td>{if $row.subject_type eq 'user'}{$LANG->getModule('featureflags_subject_user')}{else}{$LANG->getModule('featureflags_subject_session')}{/if}</td>
                        <td class="font-monospace">{$row.subject_id}{if $row.note} ({$row.note}){/if}</td>
                        <td><span class="badge text-bg-info">{$row.variant}</span></td>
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

<div class="card mb-4">
    <div class="card-header"><h5 class="mb-0">{$LANG->getModule('featureflags_audit')}</h5></div>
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
                        <td><code>{$row.action}</code></td>
                        <td>{$row.username}</td>
                    </tr>
                    {/foreach}
                </tbody>
            </table>
        </div>
    </div>
</div>

<form method="post" class="ajax-submit text-center mb-4" action="{$FORM_ACTION}" data-ff-confirm="{$LANG->getModule('featureflags_delete_confirm')}">
    <input type="hidden" name="checkss" value="{$CHECKSS}">
    <input type="hidden" name="ffaction" value="delete">
    <input type="hidden" name="id" value="{$ID}">
    <button type="submit" class="btn btn-danger"><i class="fa-solid fa-trash"></i> {$LANG->getModule('featureflags_delete')}</button>
</form>
<script>
document.addEventListener('submit', function (e) {
    var form = e.target;
    if (form && form.dataset && form.dataset.ffConfirm && !window.confirm(form.dataset.ffConfirm)) {
        e.preventDefault();
        e.stopImmediatePropagation();
    }
}, true);
</script>
{/if}

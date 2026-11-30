/**
 * NukeViet Content Management System
 * @version 5.x
 * @author VINADES.,JSC <contact@vinades.vn>
 * @copyright (C) 2009-2026 VINADES.,JSC. All rights reserved
 * @license GNU/GPL version 2 or any later version
 * @see https://github.com/nukeviet The NukeViet CMS GitHub project
 */

/*
 * Form tạo, sửa feature flag không cần viết JSON.
 * Người dùng chọn loại, đặt tên phiên bản, kéo thanh tỉ lệ, dựng điều kiện bằng các ô chọn.
 * Khi bấm lưu, script gom lại thành các trường ẩn variants, off_variant, default_rollout, rules
 * mà phía máy chủ vẫn kiểm tra như cũ.
 */
(function () {
    'use strict';

    const form = document.getElementById('ff-form');
    const dataEl = document.getElementById('ff-data');
    if (!form || !dataEl) {
        return;
    }
    const D = JSON.parse(dataEl.textContent);
    const L = D.lang;
    const O = D.options;
    const PALETTE = ['#1a73e8', '#e8710a', '#12b5cb', '#9334e6', '#e52592', '#188038', '#f9ab00', '#5f6368'];

    const state = {
        type: D.type,
        variants: [],
        off: D.off_variant,
        split: {},
        rules: []
    };

    function t(key, arg) {
        let s = L[key] || key;
        if (arg !== undefined) {
            s = s.replace('%s', arg);
        }
        return s;
    }

    function el(tag, attrs, children) {
        const e = document.createElement(tag);
        if (attrs) {
            Object.keys(attrs).forEach(function (k) {
                const v = attrs[k];
                if (v === null || v === undefined || v === false) {
                    return;
                }
                if (k === 'text') {
                    e.textContent = v;
                } else if (k === 'class') {
                    e.className = v;
                } else if (k.indexOf('on') === 0) {
                    e.addEventListener(k.substring(2), v);
                } else if (v === true) {
                    e.setAttribute(k, '');
                } else {
                    e.setAttribute(k, v);
                }
            });
        }
        (children || []).forEach(function (c) {
            if (c) {
                e.appendChild(typeof c === 'string' ? document.createTextNode(c) : c);
            }
        });
        return e;
    }

    function round1(n) {
        return Math.round(n * 10) / 10;
    }

    function color(i) {
        return PALETTE[i % PALETTE.length];
    }

    function nextKey() {
        const used = state.variants.map(function (v) {
            return v.key;
        });
        for (let i = 0; i < 26; i++) {
            const k = String.fromCharCode(97 + i);
            if (used.indexOf(k) < 0) {
                return k;
            }
        }
        return 'v' + Date.now();
    }

    function themeName(value) {
        const th = O.themes.find(function (x) {
            return x.value === value;
        });
        return th ? th.name.replace(/\s*\(.*\)$/, '') : value;
    }

    // Phiên bản mặc định theo loại
    function defaultsFor(type) {
        if (type === 'toggle') {
            return {
                variants: [
                    { key: 'off', label: t('toggle_off_label'), theme: '', extra: '' },
                    { key: 'on', label: t('toggle_on_label'), theme: '', extra: '' }
                ],
                off: 'off',
                split: { off: 50, on: 50 }
            };
        }
        if (type === 'theme') {
            const cur = O.themes.find(function (x) {
                return x.current;
            }) || O.themes[0] || { value: '' };
            const other = O.themes.find(function (x) {
                return x.value !== cur.value;
            }) || { value: '' };
            return {
                variants: [
                    { key: 'a', label: t('new_theme_a'), theme: cur.value, extra: '' },
                    { key: 'b', label: t('new_theme_b'), theme: other.value, extra: '' }
                ],
                off: 'a',
                split: { a: 50, b: 50 }
            };
        }
        return {
            variants: [
                { key: 'a', label: t('new_variant', 'A'), theme: '', extra: '' },
                { key: 'b', label: t('new_variant', 'B'), theme: '', extra: '' }
            ],
            off: 'a',
            split: { a: 50, b: 50 }
        };
    }

    // Đọc điều kiện đã lưu thành dạng ô chọn
    function parseCond(c) {
        const val = Array.isArray(c.value) ? c.value : [c.value];
        if (c.attr === 'groups' && (c.op === 'in' || c.op === 'not_in') && val.length === 1) {
            const g = String(val[0]);
            return { field: 'audience', not: c.op === 'not_in', value: g === '5' ? 'guest' : (g === '4' ? 'member' : 'g' + g) };
        }
        if (c.attr === 'is_mobile' && (c.op === 'eq' || c.op === 'neq')) {
            return { field: 'device', not: c.op === 'neq', value: String(c.value) === '1' ? 'mobile' : 'desktop' };
        }
        if (c.attr === 'lang' && (c.op === 'eq' || c.op === 'neq')) {
            return { field: 'lang', not: c.op === 'neq', value: String(c.value) };
        }
        if (c.attr === 'country' && ['in', 'not_in', 'eq', 'neq'].indexOf(c.op) >= 0) {
            return { field: 'country', not: c.op === 'not_in' || c.op === 'neq', value: val.join(', ') };
        }
        return { field: 'raw', raw: c };
    }

    // Đổi ô chọn thành điều kiện lưu trữ, null nếu chưa điền đủ
    function buildCond(c) {
        if (c.field === 'raw') {
            return c.raw;
        }
        if (!c.value) {
            return null;
        }
        if (c.field === 'audience') {
            const g = c.value === 'guest' ? 5 : (c.value === 'member' ? 4 : parseInt(c.value.substring(1), 10));
            return { attr: 'groups', op: c.not ? 'not_in' : 'in', value: [g] };
        }
        if (c.field === 'device') {
            return { attr: 'is_mobile', op: c.not ? 'neq' : 'eq', value: c.value === 'mobile' ? 1 : 0 };
        }
        if (c.field === 'lang') {
            return { attr: 'lang', op: c.not ? 'neq' : 'eq', value: c.value };
        }
        if (c.field === 'country') {
            const list = c.value.split(/[\s,;]+/).map(function (x) {
                return x.trim().toUpperCase();
            }).filter(function (x) {
                return /^[A-Z]{2}$/.test(x);
            });
            return list.length ? { attr: 'country', op: c.not ? 'not_in' : 'in', value: list } : null;
        }
        return null;
    }

    function initState() {
        if (D.id > 0 && D.variants.length) {
            state.variants = D.variants.map(function (v) {
                return { key: v.key, label: v.label, theme: v.theme, extra: v.extra };
            });
            state.off = D.off_variant;
            state.split = Object.assign({}, D.split);
            state.rules = D.rules.map(function (r) {
                return {
                    title: r.title,
                    status: r.status,
                    conds: r.conditions.map(parseCond),
                    split: Object.assign({}, r.split)
                };
            });
            // Phần còn thiếu đến 100% là của phiên bản mặc định, hiện rõ cho dễ hiểu
            fillRest(state.split);
            state.rules.forEach(function (r) {
                fillRest(r.split);
            });
        } else {
            const d = defaultsFor(state.type);
            state.variants = d.variants;
            state.off = d.off;
            state.split = d.split;
        }
    }

    function fillRest(split) {
        let sum = 0;
        state.variants.forEach(function (v) {
            sum += split[v.key] || 0;
        });
        if (sum < 100 && state.off) {
            split[state.off] = round1((split[state.off] || 0) + 100 - sum);
        }
    }

    /* ---------- Phiên bản ---------- */
    const variantsBox = document.getElementById('ff-variants');

    function renderVariants() {
        variantsBox.innerHTML = '';
        state.variants.forEach(function (v, i) {
            const row = el('div', { class: 'ff-variant d-flex flex-wrap align-items-center gap-2 p-2 mb-2 rounded border' });
            row.appendChild(el('span', { class: 'ff-dot', style: 'background:' + color(i) }));
            const label = el('input', {
                type: 'text',
                class: 'form-control',
                style: 'max-width:260px',
                value: v.label,
                maxlength: '100',
                placeholder: t('variant_label'),
                'aria-label': t('variant_label'),
                readonly: state.type === 'toggle',
                oninput: function () {
                    v.label = label.value;
                    renderSplits();
                }
            });
            row.appendChild(label);

            if (state.type === 'theme') {
                const sel = el('select', {
                    class: 'form-select',
                    style: 'max-width:260px',
                    'aria-label': t('variant_theme'),
                    onchange: function () {
                        v.theme = sel.value;
                        if (!v.label || v.label === themeName(v._lastTheme)) {
                            v.label = themeName(sel.value);
                            label.value = v.label;
                            renderSplits();
                        }
                        v._lastTheme = sel.value;
                    }
                }, [el('option', { value: '', text: '-- ' + t('theme_pick') + ' --' })]);
                O.themes.forEach(function (th) {
                    sel.appendChild(el('option', { value: th.value, text: th.name, selected: th.value === v.theme }));
                });
                v._lastTheme = v.theme;
                row.appendChild(sel);
            }

            const def = el('div', { class: 'form-check ms-auto mb-0' }, [
                el('input', {
                    type: 'radio',
                    class: 'form-check-input',
                    name: 'ff_default_ui',
                    id: 'ff-def-' + i,
                    checked: state.off === v.key,
                    onchange: function () {
                        state.off = v.key;
                    }
                }),
                el('label', { class: 'form-check-label', for: 'ff-def-' + i, text: t('variant_default') })
            ]);
            row.appendChild(def);

            if (state.type !== 'toggle') {
                row.appendChild(el('button', {
                    type: 'button',
                    class: 'btn btn-sm btn-outline-danger',
                    title: t('variant_remove'),
                    'aria-label': t('variant_remove'),
                    disabled: state.variants.length <= 2,
                    onclick: function () {
                        state.variants.splice(i, 1);
                        delete state.split[v.key];
                        state.rules.forEach(function (r) {
                            delete r.split[v.key];
                        });
                        if (state.off === v.key) {
                            state.off = state.variants[0].key;
                        }
                        renderAll();
                    }
                }, [el('i', { class: 'fa-solid fa-trash' })]));
            }

            if (state.type === 'advanced') {
                const extra = el('textarea', {
                    class: 'form-control font-monospace mt-2',
                    rows: '3',
                    spellcheck: 'false',
                    placeholder: '{"ten": "gia tri"}',
                    oninput: function () {
                        v.extra = extra.value;
                    }
                });
                extra.value = v.extra || '';
                const det = el('details', { class: 'w-100' }, [
                    el('summary', { class: 'small text-body-secondary', text: t('variant_extra') }),
                    extra,
                    el('div', { class: 'form-text', text: t('variant_extra_des') })
                ]);
                if (v.extra) {
                    det.open = true;
                }
                row.appendChild(det);
            }
            variantsBox.appendChild(row);
        });

        const addBtn = document.getElementById('ff-variant-add');
        addBtn.classList.toggle('d-none', state.type === 'toggle');
        document.getElementById('ff-theme-missing').classList.toggle('d-none', state.type !== 'theme' || O.themes.length > 1);
        document.getElementById('ff-use-theme-box').classList.toggle('d-none', state.type !== 'theme');
    }

    document.getElementById('ff-variant-add').addEventListener('click', function () {
        const k = nextKey();
        state.variants.push({ key: k, label: t('new_variant', k.toUpperCase()), theme: '', extra: '' });
        renderAll();
    });

    /* ---------- Thanh tỉ lệ ---------- */
    function splitEditor(split) {
        const box = el('div', { class: 'ff-split' });
        const bar = el('div', { class: 'ff-bar mb-2' });
        const note = el('div', { class: 'small mt-1' });

        function update() {
            bar.innerHTML = '';
            let sum = 0;
            state.variants.forEach(function (v, i) {
                const p = split[v.key] || 0;
                sum += p;
                if (p > 0) {
                    bar.appendChild(el('span', { style: 'width:' + Math.min(p, 100) + '%;background:' + color(i), title: v.label + ': ' + p + '%' }));
                }
            });
            sum = round1(sum);
            if (sum > 100) {
                note.className = 'small mt-1 text-danger fw-medium';
                note.textContent = t('split_over', sum);
            } else if (sum < 100) {
                const offV = state.variants.find(function (v) {
                    return v.key === state.off;
                });
                note.className = 'small mt-1 text-body-secondary';
                note.textContent = t('split_rest', round1(100 - sum)) + (offV ? ' (' + offV.label + ')' : '');
            } else {
                note.className = 'small mt-1 text-success';
                note.textContent = t('split_total');
            }
            box.dataset.sum = sum;
        }

        box.appendChild(bar);
        state.variants.forEach(function (v, i) {
            const val = split[v.key] || 0;
            const range = el('input', { type: 'range', class: 'form-range flex-grow-1', min: '0', max: '100', step: '1', value: String(val), 'aria-label': v.label });
            const num = el('input', { type: 'number', class: 'form-control form-control-sm text-end', style: 'width:84px', min: '0', max: '100', step: '0.1', value: String(val), 'aria-label': v.label });
            range.addEventListener('input', function () {
                split[v.key] = parseFloat(range.value) || 0;
                num.value = range.value;
                update();
            });
            num.addEventListener('input', function () {
                let n = parseFloat(num.value);
                n = isNaN(n) ? 0 : Math.max(0, Math.min(100, n));
                split[v.key] = round1(n);
                range.value = String(n);
                update();
            });
            box.appendChild(el('div', { class: 'd-flex align-items-center gap-2 mb-1' }, [
                el('span', { class: 'ff-dot', style: 'background:' + color(i) }),
                el('span', { class: 'ff-split-label text-truncate', text: v.label || v.key, title: v.label }),
                range,
                num,
                el('span', { text: '%' })
            ]));
        });
        box.appendChild(note);
        update();
        return box;
    }

    /* ---------- Nhóm đối tượng riêng ---------- */
    const rulesBox = document.getElementById('ff-rules');

    function condRow(rule, ci) {
        const c = rule.conds[ci];
        const row = el('div', { class: 'd-flex flex-wrap align-items-center gap-2 mb-2' });
        row.appendChild(el('span', { class: 'ff-cond-word text-body-secondary', text: ci === 0 ? t('segment_if') : t('segment_and') }));

        if (c.field === 'raw') {
            row.appendChild(el('code', { class: 'small', text: t('cond_raw', c.raw.attr + ' ' + c.raw.op + ' ' + JSON.stringify(c.raw.value)) }));
        } else {
            const field = el('select', { class: 'form-select form-select-sm', style: 'width:auto', 'aria-label': t('f_audience') });
            [['audience', 'f_audience'], ['device', 'f_device'], ['lang', 'f_lang'], ['country', 'f_country']].forEach(function (f) {
                field.appendChild(el('option', { value: f[0], text: t(f[1]), selected: c.field === f[0] }));
            });
            field.addEventListener('change', function () {
                c.field = field.value;
                c.value = '';
                renderRules();
            });
            const op = el('select', { class: 'form-select form-select-sm', style: 'width:auto', 'aria-label': t('op_is') }, [
                el('option', { value: '0', text: t('op_is'), selected: !c.not }),
                el('option', { value: '1', text: t('op_not'), selected: !!c.not })
            ]);
            op.addEventListener('change', function () {
                c.not = op.value === '1';
            });
            row.appendChild(field);
            row.appendChild(op);

            let value;
            if (c.field === 'country') {
                value = el('input', { type: 'text', class: 'form-control form-control-sm', style: 'width:200px', placeholder: t('v_country_ph'), value: c.value || '' });
                value.addEventListener('input', function () {
                    c.value = value.value;
                });
            } else {
                const opts = [];
                if (c.field === 'audience') {
                    opts.push(['guest', t('v_guest')], ['member', t('v_member')]);
                    O.groups.forEach(function (g) {
                        opts.push(['g' + g.id, t('v_group', g.title)]);
                    });
                } else if (c.field === 'device') {
                    opts.push(['mobile', t('v_mobile')], ['desktop', t('v_desktop')]);
                } else if (c.field === 'lang') {
                    O.langs.forEach(function (l) {
                        opts.push([l.code, l.name]);
                    });
                }
                if (!c.value && opts.length) {
                    c.value = opts[0][0];
                }
                value = el('select', { class: 'form-select form-select-sm', style: 'width:auto;max-width:260px' });
                opts.forEach(function (o) {
                    value.appendChild(el('option', { value: o[0], text: o[1], selected: c.value === o[0] }));
                });
                value.addEventListener('change', function () {
                    c.value = value.value;
                });
            }
            row.appendChild(value);
        }
        row.appendChild(el('button', {
            type: 'button',
            class: 'btn btn-sm btn-link text-danger p-0 ms-1',
            title: t('cond_remove'),
            'aria-label': t('cond_remove'),
            onclick: function () {
                rule.conds.splice(ci, 1);
                renderRules();
            }
        }, [el('i', { class: 'fa-solid fa-xmark' })]));
        return row;
    }

    function renderRules() {
        rulesBox.innerHTML = '';
        state.rules.forEach(function (rule, ri) {
            const card = el('div', { class: 'ff-rule border rounded p-3 mb-3' + (rule.status ? '' : ' opacity-75') });
            const head = el('div', { class: 'd-flex flex-wrap align-items-center gap-2 mb-2' });
            const title = el('input', {
                type: 'text',
                class: 'form-control form-control-sm fw-medium',
                style: 'max-width:320px',
                value: rule.title || '',
                placeholder: t('segment', ri + 1),
                'aria-label': t('segment', ri + 1),
                oninput: function () {
                    rule.title = title.value;
                }
            });
            head.appendChild(title);
            const skipId = 'ff-rule-skip-' + ri;
            head.appendChild(el('div', { class: 'form-check form-switch mb-0 ms-auto' }, [
                el('input', {
                    type: 'checkbox',
                    class: 'form-check-input',
                    role: 'switch',
                    id: skipId,
                    checked: !rule.status,
                    onchange: function (e) {
                        rule.status = e.target.checked ? 0 : 1;
                        card.classList.toggle('opacity-75', !rule.status);
                    }
                }),
                el('label', { class: 'form-check-label small', for: skipId, text: t('segment_off') })
            ]));
            head.appendChild(el('button', {
                type: 'button',
                class: 'btn btn-sm btn-outline-danger',
                title: t('segment_remove'),
                'aria-label': t('segment_remove'),
                onclick: function () {
                    state.rules.splice(ri, 1);
                    renderRules();
                }
            }, [el('i', { class: 'fa-solid fa-trash' })]));
            card.appendChild(head);

            rule.conds.forEach(function (c, ci) {
                card.appendChild(condRow(rule, ci));
            });
            card.appendChild(el('button', {
                type: 'button',
                class: 'btn btn-sm btn-outline-secondary mb-3',
                onclick: function () {
                    rule.conds.push({ field: 'audience', not: false, value: '' });
                    renderRules();
                }
            }, [el('i', { class: 'fa-solid fa-plus' }), ' ' + t('cond_add')]));
            card.appendChild(el('div', { class: 'small fw-medium mb-2', text: t('segment_then') }));
            card.appendChild(splitEditor(rule.split));
            rulesBox.appendChild(card);
        });
    }

    document.getElementById('ff-rule-add').addEventListener('click', function () {
        const split = {};
        // Mặc định nhóm mới thấy hết phiên bản cuối (thường là bản mới)
        state.variants.forEach(function (v, i) {
            split[v.key] = i === state.variants.length - 1 ? 100 : 0;
        });
        state.rules.push({ title: '', status: 1, conds: [{ field: 'audience', not: false, value: 'guest' }], split: split });
        renderRules();
    });

    function renderSplits() {
        const box = document.getElementById('ff-split-default');
        box.innerHTML = '';
        box.appendChild(splitEditor(state.split));
        renderRules();
    }

    function renderAll() {
        renderVariants();
        renderSplits();
    }

    /* ---------- Loại thử nghiệm ---------- */
    document.querySelectorAll('input[name="ff_type"]').forEach(function (r) {
        r.checked = r.value === state.type;
        r.addEventListener('change', function () {
            if (!r.checked || r.value === state.type) {
                return;
            }
            if (D.id > 0 && !window.confirm(t('type_change_confirm'))) {
                document.querySelector('input[name="ff_type"][value="' + state.type + '"]').checked = true;
                return;
            }
            state.type = r.value;
            const d = defaultsFor(state.type);
            state.variants = d.variants;
            state.off = d.off;
            state.split = d.split;
            state.rules = [];
            renderAll();
        });
    });

    /* ---------- Mã flag tự sinh từ tên ---------- */
    const titleInput = document.getElementById('title');
    const keyInput = document.getElementById('flag_key');
    let keyTouched = D.id > 0 && keyInput.value !== '';

    function slug(s) {
        return s.normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/đ/g, 'd').replace(/Đ/g, 'D')
            .toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '').substring(0, 80);
    }
    keyInput.addEventListener('input', function () {
        keyTouched = keyInput.value !== '';
    });
    titleInput.addEventListener('input', function () {
        if (!keyTouched) {
            keyInput.value = slug(titleInput.value);
            document.querySelectorAll('.ff-key-preview').forEach(function (e) {
                e.textContent = keyInput.value || '...';
            });
        }
    });

    /* ---------- Gom dữ liệu khi lưu ---------- */
    function toRollout(split) {
        const list = [];
        let sum = 0;
        state.variants.forEach(function (v) {
            const w = Math.round((split[v.key] || 0) * 100);
            if (w > 0) {
                list.push({ variant: v.key, weight: w });
                sum += w;
            }
        });
        return { list: list, sum: sum };
    }

    function fail(msg) {
        if (typeof nvToast === 'function') {
            nvToast(msg, 'error');
        } else {
            window.alert(msg);
        }
        return false;
    }

    function serialize() {
        if (titleInput.value.trim() === '') {
            titleInput.classList.add('is-invalid');
            titleInput.focus();
            return fail(L.err_title);
        }
        if (state.variants.length < 2) {
            return fail(L.err_min_variants);
        }
        const variants = {};
        const seen = {};
        for (const v of state.variants) {
            const label = (v.label || '').trim();
            if (label === '') {
                return fail(L.err_label);
            }
            if (seen[label.toLowerCase()]) {
                return fail(L.err_label_dup);
            }
            seen[label.toLowerCase()] = true;
            let payload = { label: label };
            if (state.type === 'theme') {
                if (!v.theme) {
                    return fail(L.err_theme);
                }
                payload.theme = v.theme;
            } else if (state.type === 'advanced' && (v.extra || '').trim() !== '') {
                let extra;
                try {
                    extra = JSON.parse(v.extra);
                } catch (e) {
                    extra = null;
                }
                if (!extra || typeof extra !== 'object' || Array.isArray(extra)) {
                    return fail(t('err_extra', label));
                }
                payload = Object.assign({}, extra, { label: label });
            }
            variants[v.key] = payload;
        }
        const def = toRollout(state.split);
        if (def.sum > 10000) {
            return fail(L.err_split);
        }
        const rules = [];
        for (const r of state.rules) {
            const conds = [];
            for (const c of r.conds) {
                const b = buildCond(c);
                if (b) {
                    conds.push(b);
                }
            }
            if (!conds.length) {
                return fail(L.err_cond);
            }
            const ro = toRollout(r.split);
            if (ro.sum > 10000) {
                return fail(L.err_split);
            }
            rules.push({ title: (r.title || '').trim(), status: r.status ? 1 : 0, conditions: conds, rollout: ro.list });
        }
        form.querySelector('[name="variants"]').value = JSON.stringify(variants);
        form.querySelector('[name="off_variant"]').value = state.off;
        form.querySelector('[name="default_rollout"]').value = JSON.stringify(def.list);
        form.querySelector('[name="rules"]').value = JSON.stringify(rules);
        return true;
    }

    // Chạy ở pha capture để gom dữ liệu trước khi bộ gửi ajax chung của admin đọc form
    document.addEventListener('submit', function (e) {
        if (e.target !== form) {
            return;
        }
        titleInput.classList.remove('is-invalid');
        if (!serialize()) {
            e.preventDefault();
            e.stopImmediatePropagation();
        }
    }, true);

    initState();
    renderAll();
})();

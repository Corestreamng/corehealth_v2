/**
 * Pharmacy till: the one place a pharmacist acts on a patient's prescriptions.
 *
 * Everything that used to open a pop-up (cart review, dispense cart, dismiss confirm,
 * quantity / price adjustment, product substitution) now happens inline on the bagged
 * line or in the till footer. The shelf (DataTables) only selects; the till acts.
 *
 * Also here:
 *  - packaging levels: quantities are set as packs (Box / Strip / tablet) with steppers;
 *  - day grouping: every shelf tab groups its rows by the day they were requested, each
 *    day with its own "Mark all";
 *  - reconcile: the bag is checked against the server on every tab switch, poll and action,
 *    so the till never shows an item in a stage it has left (the server also refuses to
 *    dispense an item whose quantity changed since it was bagged).
 *
 * Loaded after pharmacy-dispensing.js / pharmacy-stock.js / pharmacy-core.js, whose bag
 * helpers (pharmBag, pharmBagList, gatherSelectedItems, removeItemFromSelection, ...) it uses.
 */
(function ($) {
    'use strict';

    var cfg = window.WORKBENCH_CONFIG || {};

    function csrf() { return cfg.csrf || $('meta[name="csrf-token"]').attr('content'); }
    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function money(n) { return '₦' + formatMoneyPharmacy(n || 0); }
    function url(path) { return window.wbUrl ? window.wbUrl(path) : path; }
    function patientId() { return typeof currentPatient !== 'undefined' ? currentPatient : null; }
    function tableFor(type) { return { billing: '#presc_billing_table', pending: '#presc_pending_table', dispense: '#presc_dispense_table', history: '#presc_history_table' }[type]; }
    function checkClass(type) { return { billing: 'presc-billing-check', pending: 'presc-pending-check', dispense: 'presc-dispense-check' }[type]; }

    var state = {
        editor: null,      // { type, id, mode: 'qty' | 'price' | 'adapt', draft: {} }
        panel: null,       // 'dismiss' | 'dispense' (footer confirm panels)
        stock: {},         // productId -> { status: 'loading'|'ok'|'error', available, batches }
        stockStore: null,  // store the stock map was read for
        batch: {},         // product request id -> manually chosen batch id
        manualBatch: {},   // product request id -> true while the batch picker is open
        busy: false
    };

    // ------------------------------------------------------------------
    // Packaging levels
    // ------------------------------------------------------------------
    var packCache = {};
    function loadPackagings(productId) {
        if (!productId) return $.Deferred().resolve({ packagings: [], base_unit_name: 'unit' }).promise();
        if (!packCache[productId]) {
            packCache[productId] = $.get(url('/products/' + productId + '/packagings')).then(function (r) { return r; }, function () {
                delete packCache[productId];
                return { packagings: [], base_unit_name: 'unit' };
            });
        }
        return packCache[productId];
    }

    /** Levels largest first, then the base unit (packaging_id ''). */
    function levelsOf(info) {
        var levels = (info.packagings || []).filter(function (p) { return parseFloat(p.base_unit_qty) > 1; })
            .sort(function (a, b) { return b.base_unit_qty - a.base_unit_qty; })
            .map(function (p) { return { id: String(p.id), name: p.name, per: parseFloat(p.base_unit_qty) }; });
        levels.push({ id: '', name: info.base_unit_name || 'unit', per: 1 });
        return levels;
    }

    /** Counts per level: the stored breakdown when it adds up to qty, otherwise whole packs first. */
    function countsFor(levels, qty, breakdown) {
        var counts = {};
        levels.forEach(function (l) { counts[l.id] = 0; });
        if (Array.isArray(breakdown) && breakdown.length) {
            var sum = 0;
            breakdown.forEach(function (r) {
                var id = r.packaging_id ? String(r.packaging_id) : '';
                var lvl = levels.find(function (l) { return l.id === id; });
                if (lvl) { counts[id] = (counts[id] || 0) + parseFloat(r.count || 0); sum += lvl.per * parseFloat(r.count || 0); }
            });
            if (Math.ceil(sum) === Math.ceil(qty)) return counts;
            levels.forEach(function (l) { counts[l.id] = 0; });
        }
        var left = Math.max(0, qty || 0);
        levels.forEach(function (l) {
            var n = Math.floor(left / l.per);
            counts[l.id] = n;
            left -= n * l.per;
        });
        if (left > 0) counts[''] += Math.ceil(left);
        return counts;
    }

    function totalOf(levels, counts) {
        return levels.reduce(function (s, l) { return s + l.per * (parseFloat(counts[l.id]) || 0); }, 0);
    }

    function packText(levels, counts) {
        var parts = levels.filter(function (l) { return (counts[l.id] || 0) > 0; })
            .map(function (l) { return counts[l.id] + ' ' + l.name; });
        return parts.length ? parts.join(' + ') : '0';
    }

    /** "2 Box + 3 tablet" for a bagged line (filled in after the levels load). */
    function fillQtyChip(item) {
        loadPackagings(item.productId).then(function (info) {
            var levels = levelsOf(info);
            if (levels.length < 2) return; // base unit only: the plain number is clearer
            var counts = countsFor(levels, item.qty, item.packs);
            var usesPacks = levels.some(function (l) { return l.id !== '' && (counts[l.id] || 0) > 0; });
            if (!usesPacks) return; // plain units: the number alone says it
            $('#till-bag-body .till-line[data-id="' + item.id + '"] .till-qty-packs').text(packText(levels, counts) + ' · ');
        });
    }

    // ------------------------------------------------------------------
    // Rendering
    // ------------------------------------------------------------------
    function lineHtml(type, item) {
        var ed = state.editor && String(state.editor.id) === String(item.id) && state.editor.type === type ? state.editor.mode : null;
        var code = item.productCode ? '<span class="till-line-code">[' + esc(item.productCode) + ']</span>' : '';
        var rawMode = String(item.coverageMode || '').toLowerCase();
        var hmoMode = rawMode && rawMode !== 'cash' && rawMode !== 'none' && rawMode !== 'null';
        var split = (item.claims > 0 || (item.payable > 0 && hmoMode))
            ? '<div class="till-split"><span class="till-split-pay"><i class="mdi mdi-cash me-1"></i>Patient pays ' + money(item.payable) + '</span>'
              + '<span class="till-split-claim"><i class="mdi mdi-shield-check me-1"></i>HMO ' + money(item.claims) + '</span></div>'
            : '';
        var editable = type === 'billing' || type === 'pending';
        var qtyChip = '<span class="till-qty-packs"></span><strong>' + esc(item.qty) + '</strong>';
        var qty = editable
            ? '<button type="button" class="till-qty-chip' + (ed === 'qty' ? ' active' : '') + '" data-till-act="qty" title="Change the quantity in packs">' + qtyChip + ' <i class="mdi mdi-pencil"></i></button>'
            : '<span class="till-qty-chip is-static">' + qtyChip + '</span>';
        var acts = '';
        if (type === 'billing') {
            acts = actBtn('price', 'mdi-cash-edit', 'Change price', ed) + actBtn('adapt', 'mdi-swap-horizontal', 'Substitute', ed);
        } else if (type === 'pending') {
            acts = actBtn('adapt', 'mdi-swap-horizontal', 'Substitute', ed);
        }
        return '<div class="till-line' + (ed ? ' is-editing' : '') + '" data-till-type="' + type + '" data-id="' + esc(item.id) + '">'
            + '<div class="till-line-top"><span class="till-line-name">' + esc(item.name) + code + '</span>'
            + '<span class="till-line-price">' + money(item.price) + '</span>'
            + '<button type="button" class="till-line-x" data-till-act="remove" title="Take out of the till" aria-label="Take out of the till">&times;</button></div>'
            + '<div class="till-line-mid">' + qty + tillCoverageModeBadge(item.coverageMode) + '</div>'
            + (acts ? '<div class="till-line-acts">' + acts + '</div>' : '')
            + split
            + (type === 'dispense' ? '<div class="till-stock" data-pid="' + esc(item.productId) + '">' + stockHtml(item) + '</div>' : '')
            + (ed ? '<div class="till-editor" data-mode="' + ed + '">' + editorHtml(ed) + '</div>' : '')
            + '</div>';
    }

    function actBtn(mode, icon, label, ed) {
        return '<button type="button" class="till-act' + (ed === mode ? ' active' : '') + '" data-till-act="' + mode + '"><i class="mdi ' + icon + '"></i> ' + label + '</button>';
    }

    function render(data) {
        if (!data) data = gatherSelectedItems();
        var $body = $('#till-bag-body');
        if (!$body.length) return;

        $('#till-item-count, #till-count-label').text(data.totalCount);
        $('#till-grand-total, #till-head-total').text(money(data.grandTotal));
        $('#till-patient-total').text(money(data.patientTotal));
        $('#till-claims-total').text(money(data.claimsTotal));
        $('#till-claims-row').toggle(data.claimsTotal > 0);
        $('#till-print-btn, #till-dismiss-btn').prop('disabled', data.totalCount === 0);

        // Drop editors / panels whose item left the bag.
        if (state.editor && !pharmBagHas(state.editor.type, state.editor.id)) state.editor = null;
        if (data.totalCount === 0) state.panel = null;
        if (state.panel === 'dispense' && !data.dispense.length) state.panel = null;

        if (data.totalCount === 0) {
            $body.html('<div class="pharm-till-empty"><i class="mdi mdi-cart-outline"></i><p>Scan an item or tick items on the shelf to bag them</p></div>');
            $('#till-panel').remove();
            $('#till-primary-cta').prop('disabled', true).removeClass('btn-success').addClass('btn-primary')
                .html('<i class="mdi mdi-cash-register"></i> Select items').off('click');
            return;
        }

        var html = '';
        function section(title, icon, cls, items, type) {
            if (!items.length) return;
            html += '<div class="till-section"><div class="till-section-h"><span><i class="mdi ' + icon + ' ' + cls + '"></i> ' + title + '</span><span class="badge">' + items.length + '</span></div>';
            items.forEach(function (item) { html += lineHtml(type, item); });
            html += '</div>';
        }
        section(billingStageLabel(), 'mdi-cash-register', 'text-primary', data.billing, 'billing');
        section('Awaiting payment / HMO', 'mdi-clock-outline', 'text-warning', data.pending, 'pending');
        section('Ready to dispense', 'mdi-pill', 'text-success', data.dispense, 'dispense');
        if (data.dispense.length) {
            html += '<div class="till-store-line"><i class="mdi mdi-store"></i> Dispensing from <strong>'
                + esc(cfg.activeStoreName || 'no store assigned') + '</strong></div>';
        }
        $body.html(html);

        data.billing.concat(data.pending, data.dispense).forEach(fillQtyChip);
        if (state.editor) mountEditor();
        if (data.dispense.length) checkStock(data.dispense);

        renderPanel(data);
        renderCta(data);
    }

    function billingStageLabel() {
        return cfg.pharmacyRequiresBilling === false ? 'Needs quantity / billing' : 'To bill';
    }

    function renderCta(data) {
        var $cta = $('#till-primary-cta').prop('disabled', false).off('click');
        if (data.billing.length) {
            $cta.removeClass('btn-success').addClass('btn-primary')
                .html('<i class="mdi mdi-cash-register"></i> Bill ' + data.billing.length + ' item(s)')
                .on('click', function () { billPrescItems(); });
        } else if (data.dispense.length) {
            var ready = dispenseReady(data.dispense);
            $cta.removeClass('btn-primary').addClass('btn-success').prop('disabled', !ready.ok)
                .html('<i class="mdi mdi-pill"></i> ' + (ready.ok ? 'Dispense ' + data.dispense.length + ' item(s)' : esc(ready.reason)))
                .on('click', function () { openPanel('dispense'); });
        } else {
            $cta.removeClass('btn-success').addClass('btn-primary').prop('disabled', true)
                .html('<i class="mdi mdi-clock-outline"></i> Waiting for payment / HMO');
        }
    }

    // ------------------------------------------------------------------
    // Stock and batches for "Ready to dispense" lines
    // ------------------------------------------------------------------
    function checkStock(items) {
        var store = cfg.activeStoreId;
        if (!store) return;
        if (state.stockStore !== store) { state.stock = {}; state.stockStore = store; }
        items.forEach(function (item) {
            var pid = item.productId;
            if (!pid || state.stock[pid]) return;
            state.stock[pid] = { status: 'loading' };
            $.get(url('/pharmacy-workbench/product-batches'), { product_id: pid, store_id: store }).done(function (r) {
                state.stock[pid] = {
                    status: r && r.success ? 'ok' : 'error',
                    available: parseFloat((r && r.total_available) || 0),
                    batches: ((r && r.batches) || []).map(function (b) {
                        return { id: b.id, number: b.batch_number || b.name || ('BTH-' + b.id), qty: parseFloat(b.qty || b.current_qty || 0), expiry: b.expiry_date || '' };
                    })
                };
            }).fail(function () {
                state.stock[pid] = { status: 'error', available: 0, batches: [] };
            }).always(function () {
                refreshStockLines();
            });
        });
    }

    /** Re-draw only the stock rows and the CTA, so a half-typed editor is never wiped. */
    function refreshStockLines() {
        var data = gatherSelectedItems();
        data.dispense.forEach(function (item) {
            $('#till-bag-body .till-line[data-till-type="dispense"][data-id="' + item.id + '"] .till-stock').html(stockHtml(item));
        });
        renderPanel(data);
        renderCta(data);
    }

    function stockHtml(item) {
        if (!cfg.activeStoreId) return '<span class="text-danger"><i class="mdi mdi-store-alert"></i> No dispensing store assigned to you</span>';
        var s = state.stock[item.productId];
        if (!s || s.status === 'loading') return '<span class="text-muted"><i class="mdi mdi-loading mdi-spin"></i> Checking stock…</span>';
        if (s.status === 'error') return '<span class="text-warning"><i class="mdi mdi-help-circle"></i> Stock unknown</span>';
        if (s.available < item.qty) {
            return '<span class="text-danger"><i class="mdi mdi-alert-circle"></i> Only ' + s.available + ' in stock (need ' + item.qty + ')</span>';
        }
        var chosen = state.batch[item.id];
        var batch = chosen ? s.batches.find(function (b) { return String(b.id) === String(chosen); }) : s.batches[0];
        var label = batch ? esc(batch.number) + (batch.expiry ? ' · exp ' + esc(batch.expiry) : '') : 'oldest batch';
        if (state.manualBatch[item.id] && s.batches.length) {
            var opts = '<option value="">Oldest first (FIFO)</option>' + s.batches.map(function (b) {
                return '<option value="' + b.id + '"' + (String(b.id) === String(chosen) ? ' selected' : '') + (b.qty < item.qty ? ' disabled' : '') + '>'
                    + esc(b.number) + ' · ' + b.qty + ' left' + (b.expiry ? ' · exp ' + esc(b.expiry) : '') + '</option>';
            }).join('');
            return '<i class="mdi mdi-check-circle text-success"></i> ' + s.available + ' in stock'
                + '<select class="form-select form-select-sm till-batch-select" data-id="' + esc(item.id) + '">' + opts + '</select>';
        }
        return '<i class="mdi mdi-check-circle text-success"></i> ' + s.available + ' in stock · '
            + (chosen ? '' : 'FIFO ') + label
            + (s.batches.length > 1 ? ' <button type="button" class="till-link" data-till-act="batch">Change</button>' : '');
    }

    function dispenseReady(items) {
        if (!cfg.activeStoreId) return { ok: false, reason: 'No dispensing store' };
        for (var i = 0; i < items.length; i++) {
            var s = state.stock[items[i].productId];
            if (!s || s.status === 'loading') return { ok: false, reason: 'Checking stock…' };
            if (s.status === 'ok' && s.available < items[i].qty) return { ok: false, reason: 'Not enough stock' };
        }
        return { ok: true };
    }

    // ------------------------------------------------------------------
    // Footer panels: dismiss and dispense confirmation (no pop-ups)
    // ------------------------------------------------------------------
    function openPanel(name) {
        state.panel = state.panel === name ? null : name;
        renderPanel(gatherSelectedItems());
        var $p = $('#till-panel');
        if ($p.length) $p.find('textarea, .btn-confirm').first().trigger('focus');
    }

    function renderPanel(data) {
        $('#till-panel').remove();
        if (!state.panel) return;
        var html = '';
        if (state.panel === 'dismiss') {
            html = '<div class="till-panel till-panel-danger" id="till-panel">'
                + '<div class="till-panel-h"><i class="mdi mdi-close-circle"></i> Dismiss ' + data.totalCount + ' item(s)?</div>'
                + '<p class="small mb-1">They leave the patient\'s list and go to the bin, where they can be restored.</p>'
                + '<textarea class="form-control form-control-sm" id="till-dismiss-reason" rows="2" placeholder="Reason (optional)"></textarea>'
                + '<div class="till-panel-actions"><button type="button" class="btn btn-light btn-sm" data-till-act="panel-cancel">Cancel</button>'
                + '<button type="button" class="btn btn-danger btn-sm btn-confirm" data-till-act="dismiss-confirm"><i class="mdi mdi-close"></i> Dismiss</button></div></div>';
        } else if (state.panel === 'dispense') {
            var ready = dispenseReady(data.dispense);
            html = '<div class="till-panel till-panel-success" id="till-panel">'
                + '<div class="till-panel-h"><i class="mdi mdi-pill"></i> Dispense ' + data.dispense.length + ' item(s) from ' + esc(cfg.activeStoreName || 'your store') + '?</div>'
                + '<p class="small mb-1">Stock leaves the oldest batches first unless you picked a batch.</p>'
                + '<div class="till-panel-actions"><button type="button" class="btn btn-light btn-sm" data-till-act="panel-cancel">Cancel</button>'
                + '<button type="button" class="btn btn-success btn-sm btn-confirm" data-till-act="dispense-confirm"' + (ready.ok ? '' : ' disabled') + '>'
                + '<i class="mdi mdi-check"></i> Confirm dispense</button></div></div>';
        }
        $('.pharm-till-actions').first().before(html);
    }

    function dismissConfirm($btn) {
        var data = gatherSelectedItems();
        var ids = data.billing.concat(data.pending, data.dispense).map(function (i) { return i.id; });
        if (!ids.length) return;
        busy($btn, true, 'Dismissing…');
        $.ajax({
            url: url('/product-dismiss-patient-ajax'),
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrf() },
            data: { prescription_ids: ids, patient_id: patientId(), reason: ($('#till-dismiss-reason').val() || '').trim() }
        }).done(function (r) {
            if (r && r.success === false) { toastr.error(r.message || 'Could not dismiss'); return; }
            toastr.success((r && r.message) || 'Items dismissed');
            if (typeof window.pharmRefreshTrashCount === 'function') window.pharmRefreshTrashCount();
            state.panel = null;
            afterAction('dismissed');
        }).fail(function (xhr) {
            toastr.error((xhr.responseJSON && xhr.responseJSON.message) || 'Could not dismiss');
        }).always(function () { busy($btn, false); });
    }

    function dispenseConfirm($btn) {
        var data = gatherSelectedItems();
        if (!data.dispense.length || !patientId()) return;
        var expected = {};
        var batches = [];
        data.dispense.forEach(function (i) {
            expected[i.id] = i.qty;
            if (state.batch[i.id]) batches.push({ product_request_id: i.id, batch_id: state.batch[i.id] });
        });
        busy($btn, true, 'Dispensing…');
        $.ajax({
            url: window.wbRoute ? wbRoute('pharmacy.dispense-with-batch', '/pharmacy/dispense-with-batch') : '/pharmacy/dispense-with-batch',
            method: 'POST',
            data: {
                _token: csrf(),
                patient_id: patientId(),
                product_request_ids: data.dispense.map(function (i) { return i.id; }),
                store_id: cfg.activeStoreId,
                batch_selections: batches,
                expected_qty: expected
            }
        }).done(function (r) {
            toastr.success((r && r.message) || 'Dispensed');
            state.panel = null;
            state.batch = {};
            state.manualBatch = {};
            state.stock = {};
            afterAction('dispensed');
        }).fail(function (xhr) {
            var r = xhr.responseJSON || {};
            if (xhr.status === 422 && r.validation_errors) {
                var list = r.validation_errors.map(function (e) { return '<li>' + esc(e.product || 'Item') + ': ' + esc(e.error) + '</li>'; }).join('');
                toastr.error('<ul class="mb-0 ps-3">' + list + '</ul>', 'Not dispensed', { closeButton: true, timeOut: 10000, escapeHtml: false });
                state.stock = {};
                reconcile();
            } else {
                toastr.error(r.message || 'Could not dispense');
            }
        }).always(function () { busy($btn, false); });
    }

    // ------------------------------------------------------------------
    // Line editors: quantity (packs), price, substitute
    // ------------------------------------------------------------------
    function editorHtml(mode) {
        var close = '<button type="button" class="btn btn-light btn-sm" data-till-act="editor-cancel">Cancel</button>';
        if (mode === 'qty') {
            return '<div class="till-ed-h">Quantity</div>'
                + '<div class="till-packs"><span class="text-muted small"><i class="mdi mdi-loading mdi-spin"></i> Loading packs…</span></div>'
                + '<div class="till-ed-total"></div>'
                + '<input type="text" class="form-control form-control-sm till-ed-reason" maxlength="500" placeholder="Reason (optional)">'
                + '<div class="till-ed-actions">' + close + '<button type="button" class="btn btn-primary btn-sm" data-till-act="qty-apply">Apply</button></div>';
        }
        if (mode === 'price') {
            return '<div class="till-ed-h">Unit price before billing</div>'
                + '<div class="input-group input-group-sm"><span class="input-group-text">₦</span><input type="number" min="0" step="0.01" class="form-control till-ed-price"></div>'
                + '<div class="till-ed-total"></div>'
                + '<input type="text" class="form-control form-control-sm till-ed-reason" maxlength="500" placeholder="Reason (required)">'
                + '<div class="till-ed-actions">' + close + '<button type="button" class="btn btn-primary btn-sm" data-till-act="price-apply">Apply</button></div>';
        }
        return '<div class="till-ed-h">Substitute with</div>'
            + '<input type="search" class="form-control form-control-sm till-ed-search" placeholder="Type 2+ letters to search products" autocomplete="off">'
            + '<div class="till-ed-results"></div>'
            + '<div class="till-ed-chosen"></div>'
            + '<div class="till-ed-row"><label class="small mb-0">Quantity</label><input type="number" min="1" step="1" class="form-control form-control-sm till-ed-qty"></div>'
            + '<input type="text" class="form-control form-control-sm till-ed-reason" maxlength="500" placeholder="Reason (required)">'
            + '<div class="till-ed-actions">' + close + '<button type="button" class="btn btn-primary btn-sm" data-till-act="adapt-apply" disabled>Substitute</button></div>';
    }

    function editorItem() {
        return state.editor ? pharmBag[state.editor.type].get(String(state.editor.id)) : null;
    }

    function $editor() {
        return state.editor ? $('#till-bag-body .till-line[data-till-type="' + state.editor.type + '"][data-id="' + state.editor.id + '"] .till-editor') : $();
    }

    /** Fill a freshly rendered editor from the item and from any draft typed before a re-render. */
    function mountEditor() {
        var item = editorItem();
        var $ed = $editor();
        if (!item || !$ed.length) return;
        var draft = state.editor.draft || (state.editor.draft = {});
        $ed.find('.till-ed-reason').val(draft.reason || '');

        if (state.editor.mode === 'qty') {
            loadPackagings(item.productId).then(function (info) {
                if (!$ed.closest('body').length) return;
                var levels = levelsOf(info);
                var counts = draft.counts || countsFor(levels, item.qty, item.packs);
                draft.counts = counts;
                draft.levels = levels;
                $ed.find('.till-packs').html(levels.map(function (l) {
                    return '<div class="till-pack" data-level="' + esc(l.id) + '">'
                        + '<button type="button" class="till-pack-btn" data-step="-1" aria-label="Fewer ' + esc(l.name) + '">&minus;</button>'
                        + '<input type="number" min="0" step="1" inputmode="numeric" class="till-pack-input" value="' + (counts[l.id] || 0) + '" aria-label="' + esc(l.name) + '">'
                        + '<button type="button" class="till-pack-btn" data-step="1" aria-label="More ' + esc(l.name) + '">+</button>'
                        + '<span class="till-pack-name">' + esc(l.name) + (l.per > 1 ? ' <small>(' + l.per + ')</small>' : '') + '</span></div>';
                }).join(''));
                showQtyTotal();
            });
        } else if (state.editor.mode === 'price') {
            $ed.find('.till-ed-price').val(draft.price != null ? draft.price : (item.unit || 0).toFixed(2));
            showPriceTotal();
        } else {
            $ed.find('.till-ed-qty').val(draft.qty || item.qty);
            $ed.find('.till-ed-search').val(draft.term || '');
            if (draft.product) showChosen(draft.product);
        }
    }

    function showQtyTotal() {
        var d = state.editor && state.editor.draft;
        var item = editorItem();
        if (!d || !d.levels || !item) return;
        var total = Math.ceil(totalOf(d.levels, d.counts));
        var base = d.levels[d.levels.length - 1].name;
        var est = item.unit > 0 ? ' · about ' + money(item.unit * total) : '';
        $editor().find('.till-ed-total').html('= <strong>' + total + '</strong> ' + esc(base) + (total !== item.qty ? ' <span class="text-muted">(was ' + item.qty + ')</span>' : '') + est);
        $editor().find('[data-till-act="qty-apply"]').prop('disabled', total < 1);
    }

    function showPriceTotal() {
        var item = editorItem();
        if (!item) return;
        var p = parseFloat($editor().find('.till-ed-price').val());
        $editor().find('.till-ed-total').html(isNaN(p) ? '' : 'Line total <strong>' + money(p * item.qty) + '</strong> for ' + item.qty);
    }

    function showChosen(p) {
        $editor().find('.till-ed-results').empty();
        $editor().find('.till-ed-chosen').html('<span class="till-chosen"><i class="mdi mdi-check-circle text-success"></i> '
            + esc(p.product_name) + (p.product_code ? ' <small>[' + esc(p.product_code) + ']</small>' : '')
            + ' · ' + money(p.price) + ' · ' + esc(p.stock_qty || 0) + ' in stock</span>');
        $editor().find('[data-till-act="adapt-apply"]').prop('disabled', false);
    }

    var searchTimer = null;
    function searchProducts(term) {
        clearTimeout(searchTimer);
        var $res = $editor().find('.till-ed-results');
        if (term.length < 2) { $res.empty(); return; }
        searchTimer = setTimeout(function () {
            $res.html('<div class="text-muted small p-1"><i class="mdi mdi-loading mdi-spin"></i> Searching…</div>');
            $.get(url('/pharmacy-workbench/search-products'), { term: term, patient_id: patientId() }).done(function (rows) {
                rows = Array.isArray(rows) ? rows.slice(0, 8) : [];
                if (!rows.length) { $res.html('<div class="text-muted small p-1">No match</div>'); return; }
                $res.html(rows.map(function (p, i) {
                    return '<button type="button" class="till-result" data-idx="' + i + '">' + esc(p.product_name)
                        + ' <small>' + money(p.price) + ' · ' + esc(p.stock_qty || 0) + ' in stock</small></button>';
                }).join('')).data('rows', rows);
            }).fail(function () { $res.html('<div class="text-danger small p-1">Search failed</div>'); });
        }, 300);
    }

    function openEditor(type, id, mode) {
        if (state.editor && state.editor.type === type && String(state.editor.id) === String(id) && state.editor.mode === mode) {
            state.editor = null;
        } else {
            state.editor = { type: type, id: String(id), mode: mode, draft: {} };
        }
        state.panel = null;
        render();
        var $ed = $editor();
        if ($ed.length) {
            $ed[0].scrollIntoView({ block: 'nearest' });
            $ed.find('.till-ed-search, .till-ed-price').first().trigger('focus');
        }
    }

    function applyQty($btn) {
        var item = editorItem();
        var d = state.editor.draft;
        if (!item || !d.levels) return;
        var breakdown = d.levels.map(function (l) { return { packaging_id: l.id, count: parseFloat(d.counts[l.id]) || 0 }; })
            .filter(function (r) { return r.count > 0; });
        if (!breakdown.length) { toastr.warning('Set at least one pack or unit'); return; }
        var total = Math.ceil(totalOf(d.levels, d.counts));
        var type = state.editor.type;
        busy($btn, true, 'Saving…');
        $.ajax({
            url: url('/pharmacy-workbench/prescription/' + item.id + '/adjust-quantity'),
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrf() },
            data: { packaging_breakdown: breakdown, adjustment_reason: (d.reason || '').trim() || 'Quantity changed at the till' }
        }).done(function (r) {
            pharmBeep('ok');
            if (r && r.new_qty && parseInt(r.new_qty, 10) !== parseInt(item.qty, 10)) pharmBagUpdateQty(type, item.id, parseInt(r.new_qty, 10));
            else if (total !== item.qty) pharmBagUpdateQty(type, item.id, total);
            item.packs = breakdown;
            state.editor = null;
            afterEdit();
        }).fail(function (xhr) {
            toastr.error((xhr.responseJSON && xhr.responseJSON.message) || 'Could not change the quantity');
        }).always(function () { busy($btn, false); });
    }

    function applyPrice($btn) {
        var item = editorItem();
        var d = state.editor.draft;
        var price = parseFloat($editor().find('.till-ed-price').val());
        var reason = ($editor().find('.till-ed-reason').val() || '').trim();
        if (isNaN(price) || price < 0) { toastr.warning('Enter a valid price'); return; }
        if (!reason) { toastr.warning('Give a reason for the price change'); $editor().find('.till-ed-reason').trigger('focus'); return; }
        busy($btn, true, 'Saving…');
        $.ajax({
            url: url('/pharmacy-workbench/prescription/' + item.id + '/adjust-price'),
            method: 'POST',
            data: { _token: csrf(), new_price: price, adjustment_reason: reason }
        }).done(function (r) {
            toastr.success((r && r.message) || 'Price changed');
            item.unit = price;
            item.price = Math.round(price * item.qty * 100) / 100;
            item.payable = item.claims > 0 ? item.payable : item.price;
            d.price = null;
            state.editor = null;
            afterEdit();
        }).fail(function (xhr) {
            toastr.error((xhr.responseJSON && xhr.responseJSON.message) || 'Could not change the price');
        }).always(function () { busy($btn, false); });
    }

    function applyAdapt($btn) {
        var item = editorItem();
        var d = state.editor.draft;
        var reason = ($editor().find('.till-ed-reason').val() || '').trim();
        var qty = parseInt($editor().find('.till-ed-qty').val(), 10) || item.qty;
        if (!d.product) { toastr.warning('Pick the product to give instead'); return; }
        if (!reason) { toastr.warning('Give a reason for the substitution'); $editor().find('.till-ed-reason').trigger('focus'); return; }
        busy($btn, true, 'Saving…');
        $.ajax({
            url: url('/pharmacy-workbench/prescription/' + item.id + '/adapt'),
            method: 'POST',
            data: { _token: csrf(), new_product_id: d.product.id, new_qty: qty, adaptation_note: reason }
        }).done(function (r) {
            toastr.success((r && r.message) || 'Substituted');
            item.name = d.product.product_name;
            item.productId = String(d.product.id);
            item.productCode = d.product.product_code || '';
            item.packs = null;
            if (qty !== item.qty) pharmBagUpdateQty(state.editor.type, item.id, qty);
            state.editor = null;
            afterEdit();
        }).fail(function (xhr) {
            toastr.error((xhr.responseJSON && xhr.responseJSON.message) || 'Could not substitute');
        }).always(function () { busy($btn, false); });
    }

    // ------------------------------------------------------------------
    // After an action: refresh the shelf and reconcile the bag with the server
    // ------------------------------------------------------------------
    function afterEdit() {
        updateStickyActionBar();
        if (typeof refreshAllPrescTables === 'function') refreshAllPrescTables();
        reconcile();
    }

    function afterAction(kind) {
        if (kind === 'dismissed') pharmBagClearAll();
        if (typeof refreshAllPrescTables === 'function') refreshAllPrescTables();
        if (typeof loadQueueCounts === 'function') loadQueueCounts();
        if (kind === 'dispensed' && typeof window.pharmOnTillActionSuccess === 'function') {
            window.pharmOnTillActionSuccess('dispensed');
        }
        updateStickyActionBar();
    }

    var reconcileXhr = null;
    /** Ask the server where every bagged item is now; drop or update what changed. */
    function reconcile() {
        var pid = patientId();
        if (!pid || typeof window.pharmPruneBag !== 'function') return;
        var bagged = pharmBag.billing.size + pharmBag.pending.size + pharmBag.dispense.size;
        if (!bagged) return;
        if (reconcileXhr) reconcileXhr.abort();
        reconcileXhr = $.get(url('/pharmacy-workbench/patient/' + pid + '/prescription-data')).done(function (r) {
            if (pid !== patientId()) return;
            window.pharmPruneBag((r && r.items) || []);
        }).always(function () { reconcileXhr = null; });
    }

    function busy($btn, on, label) {
        state.busy = on;
        if (!$btn || !$btn.length) return;
        if (on) $btn.data('html', $btn.html()).prop('disabled', true).html('<i class="mdi mdi-loading mdi-spin"></i> ' + (label || ''));
        else $btn.prop('disabled', false).html($btn.data('html') || $btn.html());
    }

    // ------------------------------------------------------------------
    // Opening an editor from a shelf card: bag the item first, then edit it in the till
    // ------------------------------------------------------------------
    function bagAndEdit(id, mode) {
        id = String(id);
        var type = ['billing', 'pending', 'dispense'].find(function (t) { return pharmBagHas(t, id); });
        if (!type) {
            ['billing', 'pending', 'dispense'].some(function (t) {
                var cb = $('.' + checkClass(t) + '[data-id="' + id + '"]').get(0);
                if (!cb) return false;
                cb.checked = true;
                pharmCheckboxApply(t, cb);
                type = t;
                return true;
            });
        }
        if (!type) { toastr.info('Open the item\'s tab and tick it first'); return; }
        if (mode === 'price' && type !== 'billing') mode = 'qty';
        expandTill();
        openEditor(type, id, mode);
    }

    function expandTill() {
        if (typeof pharmTillMinimized !== 'undefined' && pharmTillMinimized && typeof pharmToggleTillMin === 'function') pharmToggleTillMin();
    }

    // ------------------------------------------------------------------
    // Day grouping with "Mark all" per day
    // ------------------------------------------------------------------
    function dayLabel(day) {
        if (!day) return 'Date not recorded';
        var d = new Date(day + 'T00:00:00');
        if (isNaN(d)) return day;
        var today = new Date(); today.setHours(0, 0, 0, 0);
        var diff = Math.round((today - d) / 86400000);
        var nice = d.toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short', year: d.getFullYear() === today.getFullYear() ? undefined : 'numeric' });
        if (diff === 0) return 'Today · ' + nice;
        if (diff === 1) return 'Yesterday · ' + nice;
        return nice;
    }

    function groupByDay(type) {
        var sel = tableFor(type);
        if (!$(sel).length || !$.fn.DataTable.isDataTable(sel)) return;
        var api = $(sel).DataTable();
        var $tbody = $(sel).find('tbody');
        $tbody.find('tr.pharm-day-row').remove();
        var cols = $(sel).find('thead th').length || 1;
        var rows = [];
        api.rows({ page: 'current' }).every(function () {
            var d = this.data() || {};
            rows.push({ node: this.node(), day: d.day || '' });
        });
        if (!rows.length) return;
        var counts = {};
        rows.forEach(function (r) { counts[r.day] = (counts[r.day] || 0) + 1; $(r.node).attr('data-day', r.day); });
        var last = null;
        var selectable = !!checkClass(type);
        rows.forEach(function (r) {
            if (r.day === last) return;
            last = r.day;
            var mark = selectable
                ? '<label class="pharm-day-mark"><input type="checkbox" class="form-check-input pharm-day-check" data-type="' + type + '" data-day="' + esc(r.day) + '"> Mark all</label>'
                : '';
            $(r.node).before('<tr class="pharm-day-row" data-day="' + esc(r.day) + '"><td colspan="' + cols + '"><div class="pharm-day-h">'
                + '<span class="pharm-day-name"><i class="mdi mdi-calendar-blank"></i> ' + esc(dayLabel(r.day))
                + ' <span class="badge bg-secondary-subtle text-dark">' + counts[r.day] + '</span></span>' + mark + '</div></td></tr>');
        });
        syncDayChecks(type);
    }

    function syncDayChecks(type) {
        var sel = tableFor(type);
        var cls = checkClass(type);
        if (!cls) return;
        $(sel).find('.pharm-day-check').each(function () {
            var day = $(this).data('day');
            var $boxes = $(sel).find('tbody tr[data-day="' + day + '"]:not(.pharm-day-row) .' + cls);
            var ticked = $boxes.filter(':checked').length;
            this.checked = $boxes.length > 0 && ticked === $boxes.length;
            this.indeterminate = ticked > 0 && ticked < $boxes.length;
        });
    }

    $(document).on('change', '.pharm-day-check', function () {
        var type = $(this).data('type');
        var day = String($(this).data('day'));
        var on = this.checked;
        $(tableFor(type)).find('tbody tr[data-day="' + day + '"]:not(.pharm-day-row) .' + checkClass(type)).each(function () {
            if (this.checked === on) return;
            this.checked = on;
            pharmCheckboxApply(type, this);
        });
        updateStickyActionBar(type);
        syncDayChecks(type);
    });
    // Day rows are headers, not items: never let a row click handler treat them as one.
    $(document).on('click', 'tr.pharm-day-row', function (e) {
        if (!$(e.target).is('input, label')) e.stopPropagation();
    });

    // ------------------------------------------------------------------
    // Till event wiring (delegated: the till body is re-rendered often)
    // ------------------------------------------------------------------
    $(document).on('click', '#pharm-till [data-till-act]', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var act = $(this).data('till-act');
        var $line = $(this).closest('.till-line');
        var type = $line.data('till-type');
        var id = $line.data('id');
        switch (act) {
            case 'remove': removeItemFromSelection(type, id); break;
            case 'qty': case 'price': case 'adapt': openEditor(type, id, act); break;
            case 'editor-cancel': state.editor = null; render(); break;
            case 'qty-apply': applyQty($(this)); break;
            case 'price-apply': applyPrice($(this)); break;
            case 'adapt-apply': applyAdapt($(this)); break;
            case 'batch': state.manualBatch[id] = true; refreshStockLines(); break;
            case 'panel-cancel': state.panel = null; renderPanel(gatherSelectedItems()); break;
            case 'dismiss-confirm': dismissConfirm($(this)); break;
            case 'dispense-confirm': dispenseConfirm($(this)); break;
        }
    });

    $(document).on('click', '#pharm-till .till-pack-btn', function (e) {
        e.preventDefault();
        var $inp = $(this).siblings('.till-pack-input');
        var v = Math.max(0, (parseFloat($inp.val()) || 0) + parseInt($(this).data('step'), 10));
        $inp.val(v).trigger('input');
    });
    $(document).on('input', '#pharm-till .till-pack-input', function () {
        var d = state.editor && state.editor.draft;
        if (!d || !d.counts) return;
        d.counts[String($(this).closest('.till-pack').data('level'))] = Math.max(0, parseFloat($(this).val()) || 0);
        showQtyTotal();
    });
    $(document).on('input', '#pharm-till .till-ed-reason', function () {
        if (state.editor) state.editor.draft.reason = $(this).val();
    });
    $(document).on('input', '#pharm-till .till-ed-price', function () {
        if (state.editor) state.editor.draft.price = $(this).val();
        showPriceTotal();
    });
    $(document).on('input', '#pharm-till .till-ed-qty', function () {
        if (state.editor) state.editor.draft.qty = parseInt($(this).val(), 10) || null;
    });
    $(document).on('input', '#pharm-till .till-ed-search', function () {
        if (state.editor) { state.editor.draft.term = $(this).val(); state.editor.draft.product = null; }
        $editor().find('.till-ed-chosen').empty();
        $editor().find('[data-till-act="adapt-apply"]').prop('disabled', true);
        searchProducts($(this).val().trim());
    });
    $(document).on('click', '#pharm-till .till-result', function (e) {
        e.preventDefault();
        var rows = $(this).closest('.till-ed-results').data('rows') || [];
        var p = rows[$(this).data('idx')];
        if (!p || !state.editor) return;
        state.editor.draft.product = p;
        showChosen(p);
    });
    $(document).on('change', '#pharm-till .till-batch-select', function () {
        var id = String($(this).data('id'));
        if ($(this).val()) state.batch[id] = $(this).val(); else delete state.batch[id];
        delete state.manualBatch[id];
        refreshStockLines();
    });
    $(document).on('keydown', '#pharm-till .till-editor input', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); $editor().find('[data-till-act$="-apply"]').trigger('click'); }
        if (e.key === 'Escape') { state.editor = null; render(); }
    });

    // Reconcile whenever the pharmacist changes stage tab.
    $(document).on('shown.bs.tab', '#prescSubTabs button[data-bs-toggle="tab"]', function () { reconcile(); });

    // ------------------------------------------------------------------
    // Public API + replacements for the retired pop-ups
    // ------------------------------------------------------------------
    window.PharmTill = {
        render: render,
        reconcile: reconcile,
        edit: bagAndEdit,
        openPanel: openPanel,
        groupByDay: groupByDay,
        syncDayChecks: syncDayChecks,
        reset: function () { state.editor = null; state.panel = null; state.batch = {}; state.manualBatch = {}; state.stock = {}; }
    };

    // Shelf-card buttons (and the older card views) now open the matching till editor.
    window.openQtyAdjustmentModal = function (id) { bagAndEdit(id, 'qty'); };
    window.openPriceAdjustmentModal = function (id) { bagAndEdit(id, 'price'); };
    window.openAdaptationModal = function (id) { bagAndEdit(id, 'adapt'); };
    window.showDismissModal = function () { expandTill(); openPanel('dismiss'); };
    window.dismissPrescItems = window.showDismissModal;
    window.tillDismissSelected = window.showDismissModal;
    window.openCartReviewModal = function () { expandTill(); render(); };
    window.addSelectedToCartAndOpen = function () {
        expandTill();
        if (!pharmBag.dispense.size) { toastr.info('Tick the items to dispense first'); return; }
        openPanel('dispense');
    };
    window.openDispenseCartModal = window.addSelectedToCartAndOpen;
    window.addSelectedToCart = window.addSelectedToCartAndOpen;
}(jQuery));

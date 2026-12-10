if (typeof window.wbUrl !== 'function') {
    window.wbUrl = function(path) {
        var base = (window.WORKBENCH_CONFIG && window.WORKBENCH_CONFIG.baseUrl) ? window.WORKBENCH_CONFIG.baseUrl : '';
        base = base.replace(/\/$/, '');
        var cleanPath = (path || '').replace(/^\//, '');
        return base ? (base + '/' + cleanPath) : ('/' + cleanPath);
    };
}
if (typeof window.wbRoute !== 'function') {
    window.wbRoute = function(name, fallbackPath) {
        if (window.WORKBENCH_CONFIG && window.WORKBENCH_CONFIG.routes && window.WORKBENCH_CONFIG.routes[name]) {
            return window.WORKBENCH_CONFIG.routes[name];
        }
        return window.wbUrl(fallbackPath || '');
    };
}

(function() {
    'use strict';

            // ─── State ───────────────────────────────────────────────────────────────
            var currentAxis = $('#axis-store').hasClass('active') ? 'store' : 'product';
            var currentStoreId = $('#filter-store').val();
            var reqItemIndex = 0;
            var poItemIndex = 0;
            var productRegistry = {}; // id → name map (built from rendered rows)

            // ─── Helper: show toast ───────────────────────────────────────────────────
            window.toast = function(msg, type) {
                type = type || 'success';
                var bg = type === 'success' ? '#10b981' : (type === 'warning' ? '#f59e0b' : '#ef4444');
                var $t = $('<div>')
                    .css({
                        position: 'fixed',
                        top: '20px',
                        right: '20px',
                        zIndex: 9999,
                        background: bg,
                        color: '#fff',
                        borderRadius: '8px',
                        padding: '12px 20px',
                        boxShadow: '0 4px 14px rgba(0,0,0,.2)',
                        fontSize: '0.875rem',
                        fontWeight: 600,
                        maxWidth: '360px'
                    })
                    .text(msg);
                $('body').append($t);
                setTimeout(function() {
                    $t.fadeOut(400, function() {
                        $t.remove();
                    });
                }, 3500);
            };

            // ─── Helper: format XHR error message ───────────────────────────────────────
            window.formatXhrError = function(xhr, defaultMsg) {
                if (xhr && xhr.responseJSON) {
                    if (xhr.responseJSON.errors) {
                        var msgs = [];
                        for (var k in xhr.responseJSON.errors) {
                            if (xhr.responseJSON.errors.hasOwnProperty(k)) {
                                var val = xhr.responseJSON.errors[k];
                                if (Array.isArray(val)) {
                                    msgs.push(val.join(' '));
                                } else if (typeof val === 'string') {
                                    msgs.push(val);
                                }
                            }
                        }
                        if (msgs.length) return msgs.join(' ');
                    }
                    if (xhr.responseJSON.message) {
                        return xhr.responseJSON.message;
                    }
                }
                return defaultMsg || 'Request failed';
            };

            // ─── Axis toggle ─────────────────────────────────────────────────────────
            $(document).on('click', '.axis-toggle-btn', function() {
                var axis = $(this).data('axis');
                currentAxis = axis;
                $('.axis-toggle-btn').removeClass('active');
                $(this).addClass('active');

                if (axis === 'store') {
                    $('#filter-product').val('').trigger('change');
                    $('#product-filter-group').hide();
                    $('#tally-head-product').hide();
                    $('#tally-head-store').show();
                    $('#sum-balance-chip').hide();
                    $('#sum-products-chip').show();
                } else {
                    $('#product-filter-group').show();
                    $('#tally-head-product').show();
                    $('#tally-head-store').hide();
                    $('#sum-balance-chip').show();
                    $('#sum-products-chip').hide();
                    $('#product-chips-bar').hide();
                }
            });

            function formatPackaging(qty, baseUnitName, packagings) {
                if (!packagings || packagings.length === 0 || qty === 0) return '';

                // For now, use the first packaging level as the reference
                var p = packagings[0];
                var factor = parseFloat(p.base_unit_qty) || 1;
                if (factor <= 1) return ''; // Skip if factor is 1 (redundant with base unit)

                var equiv = (Math.abs(qty) / factor).toFixed(2);
                // Clean up trailing zeros
                equiv = equiv.replace(/\.?0+$/, "");

                return ` <small class="text-muted" title="${equiv} ${p.name}">(${equiv} ${p.name})</small>`;
            }

            // ─── Load Pending Actions (AJAX) ──────────────────────────────────────────
            function loadPendingActions(storeId) {
                if (!storeId) return;

                $('.btn-refresh-panel').addClass('mdi-spin');

                $.get(wbRoute('inventory.store-workbench.tally-card.pending-actions', '/inventory/store-workbench/tally-card/pending-actions'), { store_id: storeId })
                    .done(function(res) {
                        if (!res.success) return;

                        // Update Counts
                        $('#panel-incoming-reqs h6 .badge').text(res.counts.incoming);
                        $('#panel-outgoing-reqs h6 .badge').text(res.counts.outgoing);
                        $('#panel-pos h6 .badge').text(res.counts.pos);

                        // Render Incoming
                        var incomingHtml = '';
                        if (res.incoming.length === 0) {
                            incomingHtml = '<div class="text-center text-muted py-4" style="font-size:0.84rem;"><i class="mdi mdi-check-circle-outline d-block mb-1" style="font-size:1.8rem; opacity:.4;"></i>No incoming requisitions to fulfil</div>';
                        } else {
                            $.each(res.incoming, function(_, req) {
                                var itemsHtml = '';
                                if (req.items) {
                                    $.each(req.items.slice(0, 2), function(i, item) {
                                        var pkgHint = formatPackaging(item.requested_qty, '', item.product ? item.product.packagings : []);
                                        itemsHtml += (item.product ? item.product.product_name : '—') + ' ×' + item.requested_qty + pkgHint + (i === 0 && req.items.length > 1 ? ', ' : '');
                                    });
                                    if (req.items.length > 2) itemsHtml += ' +' + (req.items.length - 2) + ' more';
                                }
                                incomingHtml += `
                                    <div class="req-row">
                                        <div>
                                            <div class="req-ref">${req.requisition_number}</div>
                                            <div class="req-meta">To: ${req.to_store ? req.to_store.store_name : '—'}</div>
                                            <div class="req-meta">${itemsHtml}</div>
                                        </div>
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="status-badge ${req.status}">${req.status.charAt(0).toUpperCase() + req.status.slice(1)}</span>
                                            <button type="button" class="btn btn-sm btn-primary btn-fulfill-req" data-req-id="${req.id}" data-req-number="${req.requisition_number}" style="border-radius:6px; font-size:0.75rem; padding:4px 10px;">
                                                <i class="mdi mdi-check"></i> Fulfil
                                            </button>
                                        </div>
                                    </div>`;
                            });
                        }
                        $('#incoming-list').html(incomingHtml);

                        // Render Outgoing
                        var outgoingHtml = '';
                        if (res.outgoing.length === 0) {
                            outgoingHtml = '<div class="text-center text-muted py-4" style="font-size:0.84rem;"><i class="mdi mdi-check-circle-outline d-block mb-1" style="font-size:1.8rem; opacity:.4;"></i>No pending outgoing requisitions</div>';
                        } else {
                            $.each(res.outgoing, function(_, req) {
                                var itemsHtml = '';
                                if (req.items) {
                                    $.each(req.items.slice(0, 2), function(i, item) {
                                        itemsHtml += (item.product ? item.product.product_name : '—') + ' ×' + item.requested_qty + (i === 0 && req.items.length > 1 ? ', ' : '');
                                    });
                                    if (req.items.length > 2) itemsHtml += ' +' + (req.items.length - 2) + ' more';
                                }
                                outgoingHtml += `
                                    <div class="req-row">
                                        <div>
                                            <div class="req-ref">${req.requisition_number}</div>
                                            <div class="req-meta">From: ${req.from_store ? req.from_store.store_name : '—'}</div>
                                            <div class="req-meta">${itemsHtml}</div>
                                        </div>
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="status-badge ${req.status}">${req.status.charAt(0).toUpperCase() + req.status.slice(1)}</span>
                                            <a href="${wbUrl('inventory/requisitions/' + req.id)}" target="_blank" class="btn btn-sm btn-outline-primary" style="border-radius:6px; font-size:0.75rem; padding:4px 10px;">
                                                <i class="mdi mdi-eye"></i> View
                                            </a>
                                        </div>
                                    </div>`;
                            });
                        }
                        $('#outgoing-list').html(outgoingHtml);

                        // Render POs
                        var poHtml = '';
                        if (res.pos.length === 0) {
                            poHtml = '<div class="text-center text-muted py-4" style="font-size:0.84rem;"><i class="mdi mdi-cart-off d-block mb-1" style="font-size:1.8rem; opacity:.4;"></i>No purchase orders pending reception</div>';
                        } else {
                            $.each(res.pos, function(_, po) {
                                var itemsHtml = '';
                                if (po.items) {
                                    $.each(po.items.slice(0, 2), function(i, item) {
                                        var pkgHint = formatPackaging(item.ordered_qty, '', item.product ? item.product.packagings : []);
                                        itemsHtml += (item.product ? item.product.product_name : '—') + ' ×' + item.ordered_qty + pkgHint + (i === 0 && po.items.length > 1 ? ', ' : '');
                                    });
                                    if (po.items.length > 2) itemsHtml += ' +' + (po.items.length - 2) + ' more';
                                }
                                poHtml += `
                                    <div class="po-row">
                                        <div>
                                            <div class="req-ref">${po.po_number}</div>
                                            <div class="req-meta">Supplier: ${po.supplier ? po.supplier.company_name : '—'}</div>
                                            <div class="req-meta">${itemsHtml}</div>
                                        </div>
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="status-badge ${po.status}">${po.status.replace(/_/g, ' ')}</span>
                                            <button type="button" class="btn btn-sm btn-receive-po" data-po-id="${po.id}" data-po-number="${po.po_number}" style="background:#8b5cf6; color:#fff; border:none; border-radius:6px; font-size:0.75rem; padding:4px 10px;">
                                                <i class="mdi mdi-download"></i> Receive
                                            </button>
                                        </div>
                                    </div>`;
                            });
                        }
                        $('#po-list').html(poHtml);

                        // Fire event so new panels (D & E) can update
                        $(document).trigger('pendingActionsLoaded', [res]);
                    })
                    .always(function() {
                        $('.btn-refresh-panel').removeClass('mdi-spin');
                    });
            }

            $('.btn-refresh-panel').on('click', function() {
                loadPendingActions(currentStoreId);
            });

            // ─── Load tally data ─────────────────────────────────────────────────────
            function loadTally() {
                var storeId = $('#filter-store').val();
                var productId = $('#filter-product').val();
                var dateFrom = $('#filter-date-from').val();
                var dateTo = $('#filter-date-to').val();

                if (!storeId) {
                    toast('Please select a store', 'error');
                    return;
                }
                if (currentAxis === 'product' && !productId) {
                    toast('Please select a product', 'error');
                    return;
                }

                currentStoreId = storeId;
                loadPendingActions(storeId);

                $('#tally-loading').addClass('show');
                $('#tally-body').html(
                    '<tr><td colspan="9" class="text-center py-4"><span class="spinner-border spinner-border-sm text-primary"></span></td></tr>'
                );
                $('#summary-strip .chip-value').text('—');
                $('#sum-opening-chip').hide();
                $('#product-chips-bar').empty().hide();

                // Update URL params without reloading
                var params = new URLSearchParams(window.location.search);
                params.set('axis', currentAxis);
                params.set('store_id', storeId);
                if (productId) params.set('product_id', productId); else params.delete('product_id');
                params.set('date_from', dateFrom);
                params.set('date_to', dateTo);
                var newUrl = window.location.pathname + '?' + params.toString();
                window.history.pushState({path: newUrl}, '', newUrl);

                $.get(wbRoute('inventory.store-workbench.tally-card.data', '/inventory/store-workbench/tally-card/data'), {
                        axis: currentAxis,
                        store_id: storeId,
                        product_id: productId || null,
                        date_from: dateFrom || null,
                        date_to: dateTo || null,
                    })
                    .done(function(res) {
                        if (!res.success) {
                            toast(res.message || 'Error loading data', 'error');
                            return;
                        }
                        renderTally(res);
                    })
                    .fail(function(xhr) {
                        var msg = xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message :
                            'Failed to load tally data';
                        toast(msg, 'error');
                        $('#tally-body').html(
                            '<tr><td colspan="9" class="tally-empty"><i class="mdi mdi-alert-circle-outline"></i>' +
                            msg + '</td></tr>');
                    })
                    .always(function() {
                        $('#tally-loading').removeClass('show');
                    });
            }

            // ─── Render tally table ───────────────────────────────────────────────────
            function renderTally(res) {
                var rows = res.transactions;
                var sum = res.summary;
                var axis = res.axis;

                // Summary strip
                if (axis === 'product') {
                    var inPkg = (rows.length > 0) ? formatPackaging(sum.total_in, rows[0].base_unit, rows[0].packaging) : '';
                    var outPkg = (rows.length > 0) ? formatPackaging(sum.total_out, rows[0].base_unit, rows[0].packaging) : '';
                    var pkgHint = (rows.length > 0) ? formatPackaging(sum.closing_balance, rows[0].base_unit, rows[0].packaging) : '';

                    // Opening balance chip (product axis only)
                    var openingBal = (sum.opening_balance !== null && sum.opening_balance !== undefined) ? sum.opening_balance : 0;
                    var openingPkg = (rows.length > 0) ? formatPackaging(openingBal, rows[0].base_unit, rows[0].packaging) : '';
                    $('#sum-opening').html(openingBal + openingPkg);
                    $('#sum-opening-chip').show();

                    $('#sum-in').html(sum.total_in + inPkg);
                    $('#sum-out').html(sum.total_out + outPkg);
                    $('#sum-balance').html((sum.closing_balance !== null ? sum.closing_balance : '—') + pkgHint);
                    $('#sum-balance-chip').show();
                    $('#sum-products-chip').hide();
                    if (sum.store_price) {
                        var sp = sum.store_price;
                        var spTag = sp.has_store_price
                            ? '<span class="badge badge-info ml-1" style="font-size:0.65rem;">Override</span>'
                            : '<span class="badge badge-light border text-muted ml-1" style="font-size:0.65rem;">Global</span>';
                        $('#sum-sale-price').html('₦' + Number(sp.sale_price || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' ' + spTag +
                            ' <button type="button" class="btn btn-xs btn-outline-primary ml-1" id="btn-tally-edit-price" title="Edit selling price for this store"><i class="mdi mdi-pencil"></i></button>');
                        $('#sum-sale-price-chip').data('store-price', sp).show();
                    } else {
                        $('#sum-sale-price-chip').hide();
                    }
                } else {
                    $('#sum-opening-chip').hide();
                    $('#sum-in').text(sum.total_in);
                    $('#sum-out').text(sum.total_out);
                    $('#sum-products').text(sum.products_touched);
                    $('#sum-balance-chip').hide();
                    $('#sum-products-chip').show();
                    $('#sum-sale-price-chip').hide();
                }

                if (rows.length === 0) {
                    var colSpan = 10;
                    $('#tally-body').html('<tr><td colspan="' + colSpan +
                        '" class="tally-empty"><i class="mdi mdi-table-search"></i>No transactions found for the selected filters</td></tr>'
                    );
                    return;
                }

                // Build product registry for chips
                productRegistry = {};
                $.each(rows, function(_, r) {
                    if (r.product_id && r.product_name) {
                        productRegistry[r.product_id] = r.product_name;
                    }
                });

                var html = '';

                // Opening balances map from backend (per product_id)
                var openingBalances = (res.summary && res.summary.opening_balances) ? res.summary.opening_balances : {};

                // Add Opening Balance row if in product axis (single product)
                if (axis === 'product' && rows.length > 0) {
                    var first = rows[0];
                    var openingBal = (res.summary.opening_balance !== null && res.summary.opening_balance !== undefined)
                        ? res.summary.opening_balance
                        : first.bal_before;
                    html += '<tr style="background:#f8fafc; border-bottom:2px solid #e2e8f0;">' +
                        '<td colspan="3" class="text-right" style="font-weight:700; color:#64748b; font-size:0.75rem; text-transform:uppercase; letter-spacing:0.025em;">Opening Balance (B/F)</td>' +
                        '<td class="text-right" style="background:#f1f5f9;">' +
                            '<div style="font-weight:700; color:#475569;">' + openingBal + '</div>' +
                            '<div style="font-size:0.7rem; color:#64748b;">' + formatPackaging(openingBal, first.base_unit, first.packaging) + '</div>' +
                        '</td>' +
                        '<td colspan="5"></td>' +
                        '</tr>';
                }

                // Track first occurrence of each product (for store axis B/F rows)
                var seenProducts = {};

                $.each(rows, function(idx, r) {
                    var dirClass = 'dir-' + r.direction;
                    var typeClass = 'type-badge ' + (r.badge_type || r.type);

                    var changeQty = r.in_qty > 0 ? r.in_qty : -r.out_qty;
                    var changeClass = changeQty > 0 ? 'qty-in' : 'qty-out';
                    var changeSign = changeQty > 0 ? '+' : '';

                    var changeCell = '<div class="' + changeClass + '" style="font-weight:700;">' + changeSign + changeQty + '</div>' +
                                     '<div style="font-size:0.7rem; opacity:0.8;">' + formatPackaging(changeQty, r.base_unit, r.packaging) + '</div>';

                    var balBeforeCell = '<div style="font-weight:600; color:#64748b;">' + r.bal_before + '</div>' +
                                        '<div style="font-size:0.7rem; color:#94a3b8;">' + formatPackaging(r.bal_before, r.base_unit, r.packaging) + '</div>';

                    var balAfterCell = '<div style="font-weight:700; color:#1e293b;">' + r.bal_after + '</div>' +
                                       '<div style="font-size:0.7rem; color:#475569;">' + formatPackaging(r.bal_after, r.base_unit, r.packaging) + '</div>';

                    var isDonationBatch = r.is_donation || r.type_label === 'Donation In';
                    var costText = isDonationBatch
                        ? '<span class="badge badge-success" style="font-size:0.68rem; font-weight:600;"><i class="mdi mdi-gift-outline mr-1"></i>Donation (₦0.00)</span>'
                        : 'Cost: ₦' + parseFloat(r.cost_price).toLocaleString(undefined, {minimumFractionDigits:2});

                    var editBatchBtn = '';
                    if (r.batch_id) {
                        editBatchBtn = '<button class="btn btn-link btn-xs p-0 text-primary ml-1 btn-row-edit-batch" title="Edit Batch Details (Quantity Locked)" ' +
                            'data-bid="' + r.batch_id + '" ' +
                            'data-bnum="' + escHtml(r.batch_number || '') + '" ' +
                            'data-bname="' + escHtml(r.batch_name || '') + '" ' +
                            'data-supid="' + (r.supplier_id || '') + '" ' +
                            'data-cost="' + (r.cost_price || 0) + '" ' +
                            'data-exp="' + (r.expiry_date && r.expiry_date !== '—' ? r.expiry_date : '') + '" ' +
                            'data-qty="' + (r.current_qty || r.in_qty || 0) + '" ' +
                            'data-notes="' + escHtml(r.notes || '') + '">' +
                            '<i class="mdi mdi-pencil" style="font-size:0.95rem; color:#3b82f6;"></i></button>';
                    }

                    var batchCell = '<div><code style="font-size:0.82rem; color:#0f172a;">' + escHtml(r.batch_number) + '</code>' + editBatchBtn + '</div>' +
                                    '<div style="font-size:0.72rem; color:#64748b;">Exp: ' + escHtml(r.expiry_date) + '</div>' +
                                    '<div style="font-size:0.72rem; color:' + (isDonationBatch ? '#15803d' : '#059669') + '; font-weight:600;">' + costText + '</div>';

                    var actionCell = '<span class="' + typeClass + '">' + escHtml(r.type_label) + '</span>' +
                                     (r.ref_url ? '<div style="margin-top:2px;"><a href="' + escHtml(r.ref_url) + '" target="_blank" style="font-size:0.72rem; text-decoration:underline;">' + escHtml(r.ref_label) + '</a></div>' :
                                     '<div style="font-size:0.72rem; color:#94a3b8;">' + escHtml(r.ref_label) + '</div>');

                    var notes = r.notes ? '<small class="text-muted" title="' + escHtml(r.notes) + '">' +
                        escHtml(r.notes.substring(0, 40)) + (r.notes.length > 40 ? '…' : '') + '</small>' : '—';

                    var voidAdjBtn = '';
                    if (r.raw_type === 'adjustment' && !r.is_voided) {
                        voidAdjBtn = '<button class="btn btn-outline-warning btn-xs px-1 py-0 ml-1 btn-row-void-adj" style="font-size:0.7rem; border-radius:4px;" title="Void Adjustment (Recorded in Error)" data-txid="' + (r.id || '') + '" data-pid="' + (r.product_id || '') + '" data-pname="' + escHtml(r.product_name || '') + '" data-bnum="' + escHtml(r.batch_number || '') + '" data-qty="' + (r.in_qty > 0 ? r.in_qty : r.out_qty) + '" data-type="' + (r.in_qty > 0 ? 'Positive (+)' : 'Negative (-)') + '" data-notes="' + escHtml(r.notes || '') + '"><i class="mdi mdi-undo-variant mr-1"></i>Void</button>';
                    } else if (r.is_voided) {
                        voidAdjBtn = '<span class="badge badge-secondary ml-1" style="font-size:0.65rem;" title="Voided: ' + escHtml(r.void_reason || '') + '">Voided</span>';
                    }

                    var returnBatchBtn = '';
                    if (r.batch_id && (r.current_qty > 0 || r.in_qty > 0) && !r.is_voided) {
                        returnBatchBtn = '<button class="btn btn-xs btn-outline-purple px-1 py-0 ml-1 btn-row-return-batch" style="color:#7c3aed; border-color:#c4b5fd; font-size:0.7rem; border-radius:4px;" title="Return Batch to Supplier" data-bid="' + r.batch_id + '" data-bnum="' + escHtml(r.batch_number || '') + '" data-pname="' + escHtml(r.product_name || '') + '" data-qty="' + (r.current_qty || r.in_qty || 0) + '" data-cost="' + (r.cost_price || 0) + '" data-supid="' + (r.supplier_id || '') + '" data-supname="' + escHtml(r.supplier_name || 'Supplier') + '"><i class="mdi mdi-undo-variant mr-1"></i>Return</button>';
                    }

                    var voidBatchBtn = '';
                    if (r.batch_id && (r.raw_type === 'in' || r.source === 'manual') && !r.is_voided && (r.current_qty > 0 || r.in_qty > 0)) {
                        voidBatchBtn = '<button class="btn btn-xs btn-outline-danger px-1 py-0 ml-1 btn-row-void-batch" style="color:#dc2626; border-color:#fca5a5; font-size:0.7rem; border-radius:4px;" title="Void Batch (Recorded in Error)" data-bid="' + r.batch_id + '" data-bnum="' + escHtml(r.batch_number || '') + '" data-qty="' + (r.current_qty || r.in_qty || 0) + '" data-cost="' + (r.cost_price || 0) + '"><i class="mdi mdi-close-octagon-outline mr-1"></i>Void</button>';
                    }

                    var editActionBtn = '';
                    if (r.batch_id) {
                        editActionBtn = '<button class="btn btn-xs btn-outline-primary px-1 py-0 ml-1 btn-row-edit-batch" style="font-size:0.7rem; border-radius:4px;" title="Edit Batch Details" ' +
                            'data-bid="' + r.batch_id + '" ' +
                            'data-bnum="' + escHtml(r.batch_number || '') + '" ' +
                            'data-bname="' + escHtml(r.batch_name || '') + '" ' +
                            'data-supid="' + (r.supplier_id || '') + '" ' +
                            'data-cost="' + (r.cost_price || 0) + '" ' +
                            'data-exp="' + (r.expiry_date && r.expiry_date !== '—' ? r.expiry_date : '') + '" ' +
                            'data-qty="' + (r.current_qty || r.in_qty || 0) + '" ' +
                            'data-notes="' + escHtml(r.notes || '') + '">' +
                            '<i class="mdi mdi-pencil mr-1"></i>Edit</button>';
                    }

                    var damageBtn = '<button class="btn btn-xs btn-outline-danger px-1 py-0 ml-1 btn-row-damage" style="font-size:0.7rem; border-radius:4px;" title="Record Store Damage" data-pid="' + (r.product_id || '') + '" data-pname="' + escHtml(r.product_name || '') + '" data-bid="' + (r.batch_id || '') + '" data-bnum="' + escHtml(r.batch_number || '') + '">' +
                        '<i class="mdi mdi-alert-octagon mr-1"></i>Damage</button>';

                    var detailsBtn = r.id ? '<button class="btn btn-xs btn-outline-secondary px-1 py-0 ml-1 btn-row-details" style="font-size:0.7rem; border-radius:4px;" title="See everything about this line" data-txid="' + r.id + '"><i class="mdi mdi-text-box-search-outline mr-1"></i>Details</button>' : '';

                    var actions = '<div class="text-right d-flex justify-content-end align-items-center gap-1 flex-wrap">' +
                        detailsBtn +
                        editActionBtn +
                        damageBtn +
                        returnBatchBtn +
                        voidBatchBtn +
                        voidAdjBtn +
                    '</div>';

                    if (axis === 'product') {
                        html += '<tr class="' + dirClass + '">' +
                            '<td style="font-size:0.78rem;"><div>' + escHtml(r.datetime.split(' ')[0] + ' ' + r.datetime.split(' ')[1]) + '</div>' +
                            '<div style="color:#94a3b8; font-size:0.7rem;">' + escHtml(r.datetime.split(' ')[2]) + '</div></td>' +
                            '<td>' + actionCell + '</td>' +
                            '<td>' + batchCell + '</td>' +
                            '<td class="text-right">' + balBeforeCell + '</td>' +
                            '<td class="text-center">' + changeCell + '</td>' +
                            '<td class="text-right">' + balAfterCell + '</td>' +
                            '<td><small>' + escHtml(r.performer) + '</small></td>' +
                            '<td>' + notes + '</td>' +
                            '<td class="text-right">' + actions + '</td>' +
                            '</tr>';
                    } else {
                        // Store axis: inject per-product Opening Balance (B/F) row on first occurrence
                        if (!seenProducts[r.product_id]) {
                            seenProducts[r.product_id] = true;
                            var openingQty = openingBalances[r.product_id] !== undefined ? openingBalances[r.product_id] : 0;
                            var openingPkgHint = formatPackaging(openingQty, r.base_unit, r.packaging);
                            html += '<tr class="tally-bf-row" data-product-id="' + r.product_id + '" style="background:#f0f9ff; border-top:2px solid #bae6fd; border-bottom:1px solid #e0f2fe;">' +
                                '<td colspan="4" style="font-weight:700; color:#0369a1; font-size:0.75rem; text-transform:uppercase; letter-spacing:0.02em; padding:6px 10px;">' +
                                    '<i class="mdi mdi-package-variant-closed mr-1"></i>' + escHtml(r.product_name) + ' — Opening Balance (B/F)' +
                                '</td>' +
                                '<td class="text-right" style="background:#e0f2fe; padding:6px 10px;">' +
                                    '<div style="font-weight:700; color:#0369a1;">' + openingQty + '</div>' +
                                    (openingPkgHint ? '<div style="font-size:0.7rem; color:#0284c7;">' + openingPkgHint + '</div>' : '') +
                                '</td>' +
                                '<td colspan="4"></td>' +
                                '</tr>';
                        }

                        html += '<tr class="' + dirClass + '" data-product-id="' + r.product_id + '">' +
                            '<td style="font-size:0.78rem;"><div>' + escHtml(r.datetime.split(' ')[0] + ' ' + r.datetime.split(' ')[1]) + '</div>' +
                            '<div style="color:#94a3b8; font-size:0.7rem;">' + escHtml(r.datetime.split(' ')[2]) + '</div></td>' +
                            '<td><div style="font-weight:600; font-size:0.82rem;">' + escHtml(r.product_name) + '</div></td>' +
                            '<td>' + actionCell + '</td>' +
                            '<td>' + batchCell + '</td>' +
                            '<td class="text-right">' + balBeforeCell + '</td>' +
                            '<td class="text-center">' + changeCell + '</td>' +
                            '<td class="text-right">' + balAfterCell + '</td>' +
                            '<td><small>' + escHtml(r.performer) + '</small></td>' +
                            '<td class="text-right">' + actions + '</td>' +
                            '</tr>';
                    }
                });

                $('#tally-body').html(html);

                // Product chips for store axis
                if (axis === 'store' && Object.keys(productRegistry).length> 0) {
                    var chipHtml = '<span class="product-chip all" data-pid="all">All Products</span>';
                    $.each(productRegistry, function(pid, name) {
                        chipHtml += '<span class="product-chip" data-pid="' + pid + '">' + escHtml(name) +
                            '</span>';
                    });
                    $('#product-chips-bar').html(chipHtml).show();
                }
            }

            // ─── Product chip filtering (client-side, store axis) ────────────────────
            $(document).on('click', '.product-chip', function() {
                $('.product-chip').removeClass('active');
                $(this).addClass('active');
                var pid = $(this).data('pid');
                if (pid === 'all') {
                    $('#tally-body tr').show();
                } else {
                    $('#tally-body tr').each(function() {
                        $(this).toggle($(this).data('product-id') == pid);
                    });
                }
            });

            // Apply filter
            $('#btn-apply-filter').on('click', loadTally);
            // Enter key on date fields
            $('#filter-date-from, #filter-date-to').on('keydown', function(e) {
                if (e.key === 'Enter') loadTally();
            });

            // Auto-load if store is pre-filled
            $(function() {
                if (currentStoreId) {
                    // Only load data if we have enough context for the axis
                    if (currentAxis === 'store' || (currentAxis === 'product' && $('#filter-product').val())) {
                        loadTally();
                    } else {
                        // Still load pending actions if store is selected
                        loadPendingActions(currentStoreId);
                    }
                }
            });

            // ─── Floating toolbar → open modals ──────────────────────────────────────
            $('#tb-new-req').on('click', function() {
                if (currentStoreId) $('#req-to-store').val(currentStoreId);
                $('#modal-new-req').modal('show');
            });
            $('#tb-add-batch').on('click', function() {
                if (currentStoreId) $('#batch-store').val(currentStoreId);
                $('#modal-add-batch').modal('show');
            });
            $('#tb-new-po').on('click', function() {
                if (currentStoreId) $('#po-store').val(currentStoreId);
                $('#modal-new-po').modal('show');
            });

            // ─── MODAL 1: New Requisition ─────────────────────────────────────────────
            // Prevent same source + destination
            $('#req-from-store, #req-to-store').on('change', function() {
                var from = $('#req-from-store').val();
                var to = $('#req-to-store').val();
                if (from && to && from === to) {
                    toast('Source and destination store cannot be the same', 'error');
                }
            });

            // Add item row
            $('#btn-add-req-item').on('click', function() {
                reqItemIndex++;
                var row = `<div class="req-item-row" data-index="${reqItemIndex}">
            <div class="row align-items-end mb-2">
                <div class="col-md-5">
                    <select name="items[${reqItemIndex}][product_id]" class="form-control req-product-select" required onchange="loadProductPackaging($(this).val(), $(this).find('option:selected').data('base-unit'), $(this).closest('.req-item-row').find('.req-packaging-select'))">
                        <option value="">— Select Product —</option>
                        // foreach start
                            <option value="" data-base-unit=""></option>
                        // foreach end
                    </select>
                </div>
                <div class="col-md-2">
                    <select name="items[${reqItemIndex}][packaging_id]" class="form-control req-packaging-select" onchange="calculateReqBaseQty(${reqItemIndex})">
                        <option value="">Base Unit</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <input type="number" name="items[${reqItemIndex}][packaging_qty]" class="form-control req-qty-input" placeholder="Qty" min="1" required oninput="calculateReqBaseQty(${reqItemIndex})">
                    <small class="text-muted req-base-qty-hint" id="req-base-qty-hint-${reqItemIndex}"></small>
                    <input type="hidden" name="items[${reqItemIndex}][requested_qty]" class="req-base-qty-hidden">
                </div>
                <div class="col-md-2">
                    <button type="button" class="btn btn-sm btn-outline-danger btn-remove-req-item w-100" style="border-radius:6px;">
                        <i class="mdi mdi-delete-outline"></i>
                    </button>
                </div>
            </div>
        </div>`;
                $('#req-items-container').append(row);

                // Initialize Select2 on all selects in the new row
                if ($.fn.select2) {
                    var $newRow = $(`.req-item-row[data-index="${reqItemIndex}"]`);
                    $newRow.find('select').not('.req-packaging-select').each(function() {
                        var $sel = $(this);
                        $sel.select2({
                            dropdownParent: $('#modal-new-req'),
                            width: '100%',
                            placeholder: $sel.find('option:first').text() || 'Select…'
                        });
                    });
                }

                updateRemoveReqButtons();
            });

            $(document).on('click', '.btn-remove-req-item', function() {
                $(this).closest('.req-item-row').remove();
                updateRemoveReqButtons();
            });

            function updateRemoveReqButtons() {
                var rows = $('.req-item-row');
                rows.find('.btn-remove-req-item').prop('disabled', rows.length <= 1);
            }

            // Submit requisition
            $('#form-new-req').on('submit', function(e) {
                e.preventDefault();
                var btn = $('#btn-submit-req').prop('disabled', true).html(
                    '<span class="spinner-border spinner-border-sm"></span> Submitting…');

                $.ajax({
                        url: wbRoute('inventory.requisitions.store', '/inventory/requisitions'),
                        method: 'POST',
                        data: $(this).serialize().replace(/requested_qty=/g, 'ignore_qty=').replace(/base_requested_qty=/g, 'requested_qty='),
                        dataType: 'json',
                    })
                    .done(function(res) {
                        if (res.success) {
                            toast('Requisition submitted successfully');
                            $('#modal-new-req').modal('hide');
                            $('#form-new-req')[0].reset();
                            reqItemIndex = 0;
                            updateRemoveReqButtons();
                            loadTally();
                        } else {
                            toast(res.message || 'Error submitting requisition', 'error');
                        }
                    })
                    .fail(function(xhr) {
                        var errors = xhr.responseJSON && xhr.responseJSON.errors ?
                            Object.values(xhr.responseJSON.errors).flat().join(' ') :
                            (xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message :
                                'Request failed');
                        toast(errors, 'error');
                    })
                    .always(function() {
                        $('#btn-submit-req').prop('disabled', false).html(
                            '<i class="mdi mdi-send mr-1"></i>Submit Requisition');
                    });
            });

            // ─── MODAL 2: Add Batch ───────────────────────────────────────────────────
            $('#form-add-batch').on('submit', function(e) {
                e.preventDefault();
                var btn = $('#btn-submit-batch').prop('disabled', true).html(
                    '<span class="spinner-border spinner-border-sm"></span> Creating…');

                $.ajax({
                        url: wbRoute('inventory.store-workbench.create-manual-batch', '/inventory/store-workbench/manual-batch'),
                        method: 'POST',
                        data: $(this).serialize(),
                        dataType: 'json',
                    })
                    .done(function(res) {
                        if (res.success) {
                            toast(res.message || 'Batch created successfully');
                            $('#modal-add-batch').modal('hide');
                            $('#form-add-batch')[0].reset();
                            if ($('#tally_is_donation').length) {
                                $('#tally_is_donation').prop('checked', false);
                                if (typeof window.toggleTallyDonation === 'function') {
                                    window.toggleTallyDonation($('#tally_is_donation')[0]);
                                }
                            }
                            loadTally();
                        } else {
                            toast(res.message || 'Error creating batch', 'error');
                        }
                    })
                    .fail(function(xhr) {
                        var errors = xhr.responseJSON && xhr.responseJSON.errors ?
                            Object.values(xhr.responseJSON.errors).flat().join(' ') :
                            (xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message :
                                'Request failed');
                        toast(errors, 'error');
                    })
                    .always(function() {
                        $('#btn-submit-batch').prop('disabled', false).html(
                            '<i class="mdi mdi-check mr-1"></i>Create Batch');
                    });
            });

            // ─── MODAL 3: Fulfill Requisition ─────────────────────────────────────────
            $(document).on('click', '.btn-fulfill-req', function() {
                var reqId = $(this).data('req-id');
                var reqNum = $(this).data('req-number');
                $('#fulfill-req-id').val(reqId);
                $('#fulfill-req-number').text('#' + reqNum);
                $('#fulfill-req-route-sub').text('');
                $('#tally-fulfill-grand-total').text('0');
                $('#btn-tally-auto-all-fifo').addClass('d-none');
                $('#fulfill-full-page-link').attr('href', wbUrl('inventory/requisitions/' + reqId) + '#fulfill-panel').removeClass('d-none');
                $('#modal-fulfill-req').modal('show');
                loadFulfillDetails(reqId);
            });

            function loadFulfillDetails(reqId) {
                $('#fulfill-modal-body').html(
                    '<div class="text-center py-4"><div class="spinner-border text-primary" role="status"></div><p class="mt-2 text-muted">Loading…</p></div>'
                );

                $.get(wbUrl('inventory/requisitions/' + reqId + '/available-batches'))
                    .done(function(res) {
                        if (!res.success) {
                            $('#fulfill-modal-body').html('<div class="alert alert-danger">' + escHtml(res
                                .message || 'Error') + '</div>');
                            return;
                        }
                        renderFulfillForm(res);
                    })
                    .fail(function(xhr) {
                        var msg = xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message :
                            'Failed to load details';
                        $('#fulfill-modal-body').html('<div class="alert alert-danger">' + escHtml(msg) + '</div>');
                    });
            }

            function tallyFulfillUpdateTotals() {
                var grandTotal = 0;
                $('#fulfill-modal-body .tally-item-transfer-total').each(function() {
                    var itemId = $(this).data('item-id');
                    var itemTotal = 0;
                    $('#fulfill-modal-body .tally-batch-qty-input[data-item-id="' + itemId + '"]').each(function() {
                        itemTotal += parseInt($(this).val(), 10) || 0;
                    });
                    $(this).text(itemTotal);
                    grandTotal += itemTotal;
                });
                $('#tally-fulfill-grand-total').text(grandTotal);
            }

            function renderFulfillForm(res) {
                var items = res.items || [];
                var reqMeta = res.requisition || {};
                var toStoreName = reqMeta.to_store_name || 'Destination Store';
                var fromStoreName = reqMeta.from_store_name || 'Source Store';
                var html = '';

                if (reqMeta.from_store_name || reqMeta.to_store_name) {
                    $('#fulfill-req-route-sub').html(
                        escHtml(fromStoreName) + ' &rarr; <strong>' + escHtml(toStoreName) + '</strong>' +
                        (reqMeta.requester_name ? (' · Requested by ' + escHtml(reqMeta.requester_name)) : '')
                    );
                }

                if (items.length === 0) {
                    $('#fulfill-modal-body').html(
                        '<div class="alert alert-warning mb-0">No pending items found to fulfill in this requisition.</div>');
                    return;
                }

                $('#btn-tally-auto-all-fifo').removeClass('d-none');

                html += `<div id="tally-fifo-override-banner" class="alert alert-warning alert-dismissible fade show mb-3" style="display:none; border-left: 4px solid #d97706;">
                    <div class="d-flex align-items-center">
                        <i class="mdi mdi-alert mr-2" style="font-size:1.3rem; color:#d97706;"></i>
                        <div class="flex-grow-1 small">
                            <strong>FIFO/FEFO Order Overridden</strong> — <span id="tally-fifo-override-detail"></span>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-warning py-0 px-2" id="tally-dismiss-fifo">Dismiss</button>
                    </div>
                </div>`;

                $.each(items, function(i, item) {
                    var baseUnit = item.base_unit_name || 'units';
                    var approvedQty = parseInt(item.approved_qty ?? item.requested_qty, 10) || 0;
                    var fulfilledQty = parseInt(item.fulfilled_qty || 0, 10) || 0;
                    var pendingQty = Math.max(0, parseInt(item.remaining_qty ?? (approvedQty - fulfilledQty), 10) || 0);
                    var pct = approvedQty > 0 ? Math.min(100, Math.round((fulfilledQty / approvedQty) * 100)) : 0;
                    var pctCls = pct >= 100 ? 'success' : (pct > 0 ? 'warning' : 'secondary');
                    var pkgHint = '';
                    if (item.packaging && item.packaging.length > 0 && item.packaging[0].base_unit_qty > 0) {
                        var p0 = item.packaging[0];
                        var packs = (pendingQty / p0.base_unit_qty).toFixed(1);
                        pkgHint = ` <small class="text-muted">(≈ ${packs} ${escHtml(p0.name)})</small>`;
                    }

                    var globalPrice = parseFloat(item.global_sale_price || 0);
                    var destPrice = parseFloat(item.dest_sale_price ?? globalPrice);
                    var hasOv = !!item.has_dest_store_price;
                    var gFmt = globalPrice.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

                    html += `<div class="card mb-3 border shadow-sm fulfill-item-row" data-item-id="${item.id}" data-pending="${pendingQty}">
                        <div class="card-body p-3">
                            <div class="d-flex flex-wrap justify-content-between align-items-start mb-2" style="gap: 8px;">
                                <div>
                                    <h6 class="mb-0 font-weight-bold text-dark">${i + 1}. ${escHtml(item.product_name)}</h6>
                                    <small class="text-muted">${escHtml(item.product_code || 'No code')} · Base Unit: ${escHtml(baseUnit)}</small>
                                </div>
                                <div class="d-flex align-items-center" style="gap: 6px;">
                                    <span class="badge badge-light border">Req: ${item.requested_qty}</span>
                                    <span class="badge badge-info">Appr: ${approvedQty}</span>
                                    <span class="badge badge-warning">Pending: ${pendingQty}${pkgHint}</span>
                                    <span class="badge badge-${parseInt(item.available_stock || 0, 10) >= pendingQty ? 'success' : 'danger'}">Avail: ${item.available_stock || 0}</span>
                                </div>
                            </div>

                            <div class="progress mb-2" style="height: 6px;">
                                <div class="progress-bar bg-${pctCls}" style="width: ${pct}%"></div>
                            </div>

                            <div class="d-flex flex-wrap align-items-center justify-content-between bg-light border rounded px-3 py-2 mb-2" style="gap: 8px;">
                                <div class="small">
                                    <span class="text-muted">Global Sale Price:</span>
                                    <strong>₦${gFmt}</strong> / ${escHtml(baseUnit)}
                                    <span class="badge ${hasOv ? 'badge-info' : 'badge-light border text-muted'} ml-1">
                                        ${hasOv ? 'Store Override Active' : 'Using Global Default'}
                                    </span>
                                </div>
                                <div class="d-flex flex-wrap align-items-start" style="gap: 6px;">
                                    <label class="small font-weight-bold mb-0 text-nowrap mt-1" for="tally-dest-price-${item.product_id}">
                                        ${escHtml(toStoreName)} Price (₦):
                                    </label>
                                    <select class="form-control form-control-sm tally-dest-price-unit"
                                            data-target="#tally-dest-price-${item.product_id}"
                                            style="width: 155px;">
                                        <option value="1" data-factor="1" data-pkg-name="${escHtml(baseUnit)}">${escHtml(baseUnit)} (Base Unit, 1)</option>
                                        ${(item.packaging || []).map(p => {
                                            var pf = parseFloat(p.base_unit_qty || 1) || 1;
                                            return pf > 1 ? `<option value="${pf}" data-factor="${pf}" data-pkg-name="${escHtml(p.name)}">${escHtml(p.name)} (${pf} ${escHtml(baseUnit)})</option>` : '';
                                        }).join('')}
                                    </select>
                                    <div style="min-width: 135px;">
                                        <input type="number" step="0.01" min="0"
                                               id="tally-dest-price-${item.product_id}"
                                               name="store_sale_prices[${item.product_id}]"
                                               class="form-control form-control-sm tally-dest-price-input"
                                               data-base-unit="${escHtml(baseUnit)}"
                                               data-packagings='${JSON.stringify(item.packaging || []).replace(/'/g, "&#39;")}'
                                               style="width: 125px; font-weight: 600;"
                                               value="${destPrice.toFixed(2)}">
                                    </div>
                                    <button type="button" class="btn btn-xs btn-outline-secondary tally-reset-dest-price-btn mt-1"
                                            data-target="#tally-dest-price-${item.product_id}"
                                            data-global="${globalPrice.toFixed(2)}"
                                            title="Reset to product global default">Default</button>
                                </div>
                            </div>

                            <input type="hidden" name="items[${i}][requisition_item_id]" value="${item.id}">
                            <input type="hidden" name="items[${i}][product_id]" value="${item.product_id}">`;

                    if (item.available_batches && item.available_batches.length > 0) {
                        var pkgOpts = `<option value="" data-factor="1">${escHtml(baseUnit)} (base)</option>`;
                        $.each(item.packaging || [], function(_, p) {
                            var pf = parseFloat(p.base_unit_qty || 1) || 1;
                            pkgOpts += `<option value="${p.id}" data-factor="${pf}">${escHtml(p.name)} (${pf} ${escHtml(baseUnit)})</option>`;
                        });

                        html += `<div class="d-flex justify-content-end mb-2">
                            <button type="button" class="btn btn-xs btn-outline-primary tally-auto-fifo-item-btn" data-item-id="${item.id}" data-pending="${pendingQty}">
                                <i class="mdi mdi-auto-fix mr-1"></i>Auto-Fill FIFO (${pendingQty})
                            </button>
                        </div>
                        <div class="table-responsive"><table class="table table-sm table-hover mb-0 bg-white border">
                        <thead class="thead-light">
                            <tr>
                                <th>Batch</th>
                                <th class="text-center">Available</th>
                                <th class="text-center">Expiry</th>
                                <th class="text-center">Cost (₦)</th>
                                <th class="text-center" style="width: 165px;">Unit</th>
                                <th class="text-center" style="width: 120px;">Transfer Qty</th>
                            </tr>
                        </thead><tbody>`;

                        $.each(item.available_batches, function(_, batch) {
                            var costVal = parseFloat(batch.cost_price || 0);
                            var costFmt = costVal.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                            var costCell = costVal === 0 ? '<span class="text-muted small">Donation</span>' : `<span class="text-success font-weight-bold">₦${costFmt}</span>`;

                            html += `<tr>
                                <td>
                                    <strong>${escHtml(batch.batch_name || ('Batch #' + batch.id))}</strong>
                                    ${batch.batch_number ? ('<br><small class="text-muted"><code>' + escHtml(batch.batch_number) + '</code></small>') : ''}
                                </td>
                                <td class="text-center">
                                    <span class="badge badge-${batch.current_qty > 10 ? 'success' : (batch.current_qty > 0 ? 'warning' : 'danger')}">${batch.current_qty} ${escHtml(baseUnit)}</span>
                                </td>
                                <td class="text-center">${escHtml(batch.expiry_date || 'N/A')}</td>
                                <td class="text-center">${costCell}</td>
                                <td class="text-center">
                                    <select class="form-control form-control-sm tally-batch-unit-select"
                                            data-batch-id="${batch.id}" data-item-id="${item.id}" data-base-unit="${escHtml(baseUnit)}">
                                        ${pkgOpts}
                                    </select>
                                </td>
                                <td class="text-center">
                                    <input type="number" class="form-control form-control-sm tally-batch-display-qty"
                                           value="0" min="0" step="any"
                                           data-batch-id="${batch.id}" data-item-id="${item.id}" style="font-weight: 600;">
                                    <input type="hidden" name="items[${i}][batches][${batch.id}]"
                                           class="tally-batch-qty-input" value="0"
                                           data-batch-id="${batch.id}" data-item-id="${item.id}"
                                           data-available="${batch.current_qty}" data-pending="${pendingQty}">
                                    <small class="text-muted tally-batch-base-hint" style="display:none; font-size:0.7rem;"></small>
                                </td>
                            </tr>`;
                        });

                        html += `</tbody>
                        <tfoot>
                            <tr class="bg-light">
                                <td colspan="5" class="text-right"><strong>Total to Transfer:</strong></td>
                                <td class="text-center">
                                    <strong class="tally-item-transfer-total text-primary" data-item-id="${item.id}">0</strong>
                                    <span class="text-muted small">/ ${pendingQty} ${escHtml(baseUnit)}</span>
                                </td>
                            </tr>
                        </tfoot></table></div>`;
                    } else {
                        html += '<div class="alert alert-warning py-2 mb-0"><i class="mdi mdi-alert mr-1"></i>No stock available in source store</div>';
                    }

                    html += '</div></div>';
                });

                $('#fulfill-modal-body').html(html);
                if (window.PackagingPriceHelper) {
                    $('#fulfill-modal-body .tally-dest-price-input').each(function() {
                        var pkgs = [];
                        try { pkgs = JSON.parse($(this).attr('data-packagings') || '[]'); } catch (e) {}
                        window.PackagingPriceHelper.attachMirrorConverter(this, {
                            baseUnit: $(this).attr('data-base-unit') || 'Unit',
                            packagings: pkgs,
                        });
                    });
                }
                tallyFulfillUpdateTotals();
            }

            $(document).on('change', '.tally-dest-price-unit', function() {
                var target = document.querySelector($(this).data('target'));
                if (!target || !target._pkgConverter || !window.PackagingPriceHelper) return;
                var meta = window.PackagingPriceHelper.selectedUnitMeta(this);
                target._pkgConverter.setUnit(meta.factor, meta.pkgName);
            });

            $(document).on('click', '.tally-reset-dest-price-btn', function() {
                var target = document.querySelector($(this).data('target'));
                if (!target) return;
                target.value = $(this).data('global');
                target.dispatchEvent(new Event('pkg:sync'));
            });

            $(document).on('click', '#tally-dismiss-fifo', function() {
                $('#tally-fifo-override-banner').slideUp(150);
            });

            function syncTallyBatchRow($row) {
                var $display = $row.find('.tally-batch-display-qty');
                var $hidden = $row.find('.tally-batch-qty-input');
                var $unit = $row.find('.tally-batch-unit-select');
                var $hint = $row.find('.tally-batch-base-hint');
                var itemId = $hidden.data('item-id');
                var available = parseInt($hidden.data('available'), 10) || 0;
                var pending = parseInt($hidden.data('pending'), 10) || 0;
                var factor = parseFloat($unit.find('option:selected').data('factor')) || 1;
                var displayVal = parseFloat($display.val()) || 0;
                if (displayVal < 0) { displayVal = 0; $display.val(0); }

                var baseVal = Math.round(displayVal * factor);
                var otherBatchesTotal = 0;
                $('#fulfill-modal-body .tally-batch-qty-input[data-item-id="' + itemId + '"]').not($hidden).each(function() {
                    otherBatchesTotal += parseInt($(this).val(), 10) || 0;
                });
                var maxAllowed = Math.min(available, Math.max(0, pending - otherBatchesTotal));
                if (baseVal > maxAllowed) {
                    baseVal = maxAllowed;
                    var adjDisplay = factor > 1 ? Math.floor((baseVal / factor) * 100) / 100 : baseVal;
                    $display.val(adjDisplay);
                    baseVal = Math.round(adjDisplay * factor);
                }

                $hidden.val(baseVal);
                if (factor > 1 && baseVal > 0) {
                    $hint.text('= ' + baseVal + ' ' + ($unit.data('base-unit') || 'units')).show();
                } else {
                    $hint.hide();
                }

                if (baseVal > 0) {
                    var $all = $('#fulfill-modal-body .tally-batch-qty-input[data-item-id="' + itemId + '"]');
                    var idx = $all.index($hidden);
                    var fifoBroken = false;
                    var firstBatchLabel = '';
                    $all.each(function(k) {
                        if (k < idx) {
                            var used = parseInt($(this).val(), 10) || 0;
                            var avail = parseInt($(this).data('available'), 10) || 0;
                            if (used < avail) {
                                fifoBroken = true;
                                firstBatchLabel = $(this).closest('tr').find('td:first strong').text() || ('Batch #' + (k + 1));
                                return false;
                            }
                        }
                    });
                    if (fifoBroken) {
                        $('#tally-fifo-override-detail').html('Transferring from a newer batch while <strong>' + escHtml(firstBatchLabel) + '</strong> still has stock.');
                        $('#tally-fifo-override-banner').slideDown(150);
                    }
                }
                tallyFulfillUpdateTotals();
            }

            $(document).on('change', '.tally-batch-unit-select', function() {
                syncTallyBatchRow($(this).closest('tr'));
            });
            $(document).on('input', '.tally-batch-display-qty', function() {
                syncTallyBatchRow($(this).closest('tr'));
            });

            function autoFillItemFifo($card) {
                var remaining = parseInt($card.data('pending'), 10) || 0;
                $card.find('.tally-batch-unit-select').val('');
                $card.find('tr').each(function() {
                    var $hidden = $(this).find('.tally-batch-qty-input');
                    if (!$hidden.length) return;
                    var avail = parseInt($hidden.data('available'), 10) || 0;
                    var take = remaining > 0 ? Math.min(avail, remaining) : 0;
                    $(this).find('.tally-batch-display-qty').val(take);
                    $hidden.val(take);
                    $(this).find('.tally-batch-base-hint').hide();
                    remaining -= take;
                });
                tallyFulfillUpdateTotals();
            }

            $(document).on('click', '.tally-auto-fifo-item-btn', function() {
                autoFillItemFifo($(this).closest('.fulfill-item-row'));
            });
            $(document).on('click', '#btn-tally-auto-all-fifo', function() {
                $('#fulfill-modal-body .fulfill-item-row').each(function() {
                    autoFillItemFifo($(this));
                });
            });

            $('#form-fulfill-req').on('submit', function(e) {
                e.preventDefault();
                var reqId = $('#fulfill-req-id').val();
                if (!reqId) return;
                var totalTransfer = parseInt($('#tally-fulfill-grand-total').text(), 10) || 0;
                if (totalTransfer <= 0) {
                    toast('Please enter quantities to transfer', 'error');
                    return;
                }
                var btn = $('#btn-submit-fulfill').prop('disabled', true).html(
                    '<span class="spinner-border spinner-border-sm"></span> Fulfilling…');

                $.ajax({
                        url: wbUrl('inventory/requisitions/' + reqId + '/fulfill'),
                        method: 'POST',
                        data: $(this).serialize(),
                        dataType: 'json',
                    })
                    .done(function(res) {
                        if (res.success) {
                            toast(res.message || 'Requisition fulfilled successfully');
                            $('#modal-fulfill-req').modal('hide');
                            loadTally();
                            location.reload(); // refresh pending panels
                        } else {
                            toast(res.message || 'Error fulfilling requisition', 'error');
                        }
                    })
                    .fail(function(xhr) {
                        var msg = xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message :
                            'Request failed';
                        toast(msg, 'error');
                    })
                    .always(function() {
                        $('#btn-submit-fulfill').prop('disabled', false).html(
                            '<i class="mdi mdi-truck-delivery mr-1"></i>Process Transfer');
                    });
            });

            // ─── MODAL 4: New PO ──────────────────────────────────────────────────────
            $('#btn-add-po-item').on('click', function() {
                poItemIndex++;
                var row = `<div class="po-item-row" data-index="${poItemIndex}">
            <div class="row align-items-end mb-2">
                <div class="col-md-4">
                    <select name="items[${poItemIndex}][product_id]" class="form-control po-product-select" required onchange="loadProductPackaging($(this).val(), $(this).find('option:selected').data('base-unit'), $(this).closest('.po-item-row').find('.po-packaging-select'))">
                        <option value="">— Select Product —</option>
                        // foreach start
                            <option value="" data-base-unit=""></option>
                        // foreach end
                    </select>
                </div>
                <div class="col-md-2">
                    <select name="items[${poItemIndex}][packaging_id]" class="form-control po-packaging-select" onchange="calculatePoBaseQty(${poItemIndex})">
                        <option value="">Base Unit</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <input type="number" name="items[${poItemIndex}][packaging_qty]" class="form-control po-qty-input" placeholder="Qty" min="1" required oninput="calculatePoBaseQty(${poItemIndex})">
                    <small class="text-muted po-base-qty-hint" id="po-base-qty-hint-${poItemIndex}"></small>
                    <input type="hidden" name="items[${poItemIndex}][ordered_qty]" class="po-base-qty-hidden">
                </div>
                <div class="col-md-2">
                    <input type="number" name="items[${poItemIndex}][unit_cost]" class="form-control po-cost-input" placeholder="Unit Cost" step="0.01" min="0" required oninput="calculatePoBaseQty(${poItemIndex})">
                    <input type="hidden" name="items[${poItemIndex}][base_unit_cost]" class="po-base-cost-hidden">
                </div>
                <div class="col-md-2">
                    <button type="button" class="btn btn-sm btn-outline-danger btn-remove-po-item w-100" style="border-radius:6px;">
                        <i class="mdi mdi-delete-outline"></i>
                    </button>
                </div>
            </div>
        </div>`;
                $('#po-items-container').append(row);

                // Initialize Select2 on all selects in the new row
                if ($.fn.select2) {
                    var $newRow = $(`.po-item-row[data-index="${poItemIndex}"]`);
                    $newRow.find('select').not('.po-packaging-select').each(function() {
                        var $sel = $(this);
                        $sel.select2({
                            dropdownParent: $('#modal-new-po'),
                            width: '100%',
                            placeholder: $sel.find('option:first').text() || 'Select…'
                        });
                    });
                }

                updateRemovePoButtons();
            });

            $(document).on('click', '.btn-remove-po-item', function() {
                $(this).closest('.po-item-row').remove();
                updateRemovePoButtons();
            });

            function updateRemovePoButtons() {
                var rows = $('.po-item-row');
                rows.find('.btn-remove-po-item').prop('disabled', rows.length <= 1);
            }

            function submitPo(action) {
                var formData = $('#form-new-po').serialize() + '&action=' + action;
                var btn = action === 'submit' ? $('#btn-submit-po') : $('#btn-save-po');
                btn.prop('disabled', true).prepend('<span class="spinner-border spinner-border-sm mr-1"></span>');

                $.ajax({
                        url: wbRoute('inventory.purchase-orders.store', '/inventory/purchase-orders'),
                        method: 'POST',
                        data: formData.replace(/ordered_qty=/g, 'ignore_qty=').replace(/base_ordered_qty=/g, 'ordered_qty=').replace(/unit_cost=/g, 'ignore_cost=').replace(/base_unit_cost=/g, 'unit_cost='),
                        dataType: 'json',
                    })
                    .done(function(res) {
                        if (res.success) {
                            toast(res.message || 'Purchase order created');
                            $('#modal-new-po').modal('hide');
                            $('#form-new-po')[0].reset();
                            poItemIndex = 0;
                            updateRemovePoButtons();
                            loadTally();
                        } else {
                            toast(res.message || 'Error creating PO', 'error');
                        }
                    })
                    .fail(function(xhr) {
                        var errors = xhr.responseJSON && xhr.responseJSON.errors ?
                            Object.values(xhr.responseJSON.errors).flat().join(' ') :
                            (xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message :
                                'Request failed');
                        toast(errors, 'error');
                    })
                    .always(function() {
                        btn.prop('disabled', false);
                        $('#btn-save-po').html('<i class="mdi mdi-content-save mr-1"></i>Save Draft');
                        $('#btn-submit-po').html('<i class="mdi mdi-send mr-1"></i>Submit PO');
                    });
            }

            $('#btn-save-po').on('click', function(e) {
                e.preventDefault();
                submitPo('save');
            });
            $('#btn-submit-po').on('click', function() {
                submitPo('submit');
            });

            // ─── MODAL 5: Receive PO ──────────────────────────────────────────────────
            $(document).on('click', '.btn-receive-po', function() {
                var poId = $(this).data('po-id');
                var poNum = $(this).data('po-number');
                $('#receive-po-id').val(poId);
                $('#receive-po-number').text(poNum);
                $('#modal-receive-po').modal('show');
                loadReceiveDetails(poId);
            });

            function loadReceiveDetails(poId) {
                $('#receive-modal-body').html(
                    '<div class="text-center py-4"><div class="spinner-border" role="status" style="color:#8b5cf6;"></div><p class="mt-2 text-muted">Loading PO details…</p></div>'
                );

                $.get(wbUrl('inventory/purchase-orders/' + poId))
                    .done(function(res) {
                        // For PO show, we need to build a form from items
                        // Fetch PO data via the receive page endpoint
                    })
                    .fail(function() {});

                // Fetch from receive page endpoint (server renders items)
                $.get(wbUrl('inventory/purchase-orders/' + poId + '/receive'))
                    .done(function(html) {
                        // Extract items table from the page
                        var $page = $($.parseHTML(html));
                        var items = [];

                        // Try to find PO items from JSON in page or build our own form
                        // We build a simple receive form using data attributes
                        $.get(wbUrl('inventory/purchase-orders/' + poId), {
                                _accept: 'json'
                            }, null, 'json')
                            .done(function(poRes) {})
                            .fail(function() {});

                        // Build the receive form directly
                        buildReceiveForm(poId);
                    })
                    .fail(function(xhr) {
                        buildReceiveForm(poId);
                    });
            }

            function buildReceiveForm(poId) {
                // We fetch the PO via the existing JSON endpoint
                // Since there's no dedicated PO JSON endpoint, we call the show page and parse
                // Instead, use an inline AJAX approach by re-fetching PO data from our tally data context
                // and building form fields manually per the known PO items

                // Simple approach: show a message and link to the full receive page
                $('#receive-modal-body').html(
                    '<div class="alert alert-info mb-3">For complex receives with batch numbers, use the full receive page.</div>' +
                    '<div id="receive-items-container"></div>'
                );

                // Fetch the PO's pending items from the server
                $.ajax({
                        url: wbUrl('inventory/purchase-orders/' + poId),
                        method: 'GET',
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                    })
                    .done(function(res) {
                        if (res && res.items) {
                            renderReceiveItems(res.items);
                        } else {
                            $('#receive-modal-body').html(
                                '<div class="alert alert-warning">Could not load PO items inline. ' +
                                '<a href="' + wbUrl('inventory/purchase-orders/' + poId + '/receive') +
                                '" target="_blank" class="alert-link">Open receive page <i class="mdi mdi-open-in-new"></i></a></div>'
                            );
                        }
                    })
                    .fail(function() {
                        $('#receive-modal-body').html(
                            '<div class="alert alert-warning mb-0">Could not load PO items inline. ' +
                            '<a href="' + wbUrl('inventory/purchase-orders/' + poId + '/receive') +
                            '" target="_blank" class="alert-link">Open full receive page <i class="mdi mdi-open-in-new"></i></a></div>'
                        );
                    });
            }

            function renderReceiveItems(items) {
                var html = '<div class="mb-2"><strong>' + items.length + ' item(s) to receive</strong></div>';
                $.each(items, function(i, item) {
                    var remaining = (item.ordered_qty || 0) - (item.received_qty || 0);
                    var productId = item.product_id;
                    html += `<div class="card-modern mb-3 receive-item-row" style="border-left:3px solid #8b5cf6;" data-index="${i}">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <strong>${escHtml(item.product ? item.product.product_name : 'Product #' + item.product_id)}</strong>
                        <span class="badge badge-secondary">Remaining: ${remaining} base units</span>
                    </div>
                    <input type="hidden" name="items[${i}][item_id]" value="${item.id}">
                    <div class="row align-items-end">
                        <div class="col-md-2">
                            <label class="small font-weight-bold">Packaging</label>
                            <select name="items[${i}][packaging_id]" class="form-control form-control-sm rec-packaging-select" onchange="updateRecBaseQty(${i}, ${remaining})">
                                <option value="">Base Unit</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="small font-weight-bold">Qty <span class="text-danger">*</span></label>
                            <input type="number" name="items[${i}][qty]" class="form-control form-control-sm rec-qty-input" min="1" value="${remaining}" required oninput="updateRecBaseQty(${i}, ${remaining})">
                            <small class="text-muted rec-base-qty-hint"></small>
                            <input type="hidden" name="items[${i}][base_qty]" class="rec-base-qty-hidden" value="${remaining}">
                        </div>
                        <div class="col-md-3">
                            <label class="small font-weight-bold">Batch <span class="text-danger">*</span></label>
                            <input type="text" name="items[${i}][batch_number]" class="form-control form-control-sm" maxlength="100" required>
                        </div>
                        <div class="col-md-2">
                            <label class="small font-weight-bold">Expiry</label>
                            <input type="date" name="items[${i}][expiry_date]" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-3">
                            <label class="small font-weight-bold">Cost (per Unit) <span class="text-danger">*</span></label>
                            <input type="number" name="items[${i}][actual_cost]" class="form-control form-control-sm rec-cost-input" step="0.01" min="0" value="${item.unit_cost || ''}" required oninput="updateRecBaseQty(${i}, ${remaining})">
                            <input type="hidden" name="items[${i}][base_actual_cost]" class="rec-base-cost-hidden" value="${item.unit_cost || ''}">
                        </div>
                    </div>
                </div>
            </div>`;

                    // Fetch packaging for this product
                    if (productId) {
                        $.get(wbRoute('products.packagings', '/products/:id/packagings').replace(':id', productId))
                            .done(function(res) {
                                if (res.packagings) {
                                    var $sel = $(`.receive-item-row[data-index="${i}"] .rec-packaging-select`);
                                    $sel.data('prev-factor', 1);
                                    $.each(res.packagings, function(_, p) {
                                        $sel.append(`<option value="${p.id}" data-qty="${p.base_unit_qty}">${p.name} (${p.base_unit_qty})</option>`);
                                    });
                                }
                            });
                    }
                });

                html += `<div class="row mt-2">
            <div class="col-md-6">
                <label class="small font-weight-bold">Invoice Number</label>
                <input type="text" name="invoice_number" class="form-control form-control-sm" maxlength="100">
            </div>
            <div class="col-md-6">
                <label class="small font-weight-bold">Receiving Notes</label>
                <textarea name="receiving_notes" class="form-control form-control-sm" rows="2"></textarea>
            </div>
        </div>`;

                $('#receive-modal-body').html(html);
            }

            $('#form-receive-po').on('submit', function(e) {
                e.preventDefault();
                var poId = $('#receive-po-id').val();
                if (!poId) return;
                var btn = $('#btn-submit-receive').prop('disabled', true).html(
                    '<span class="spinner-border spinner-border-sm"></span> Processing…');

                $.ajax({
                        url: wbUrl('inventory/purchase-orders/' + poId + '/receive'),
                        method: 'POST',
                        data: $(this).serialize().replace(/qty=/g, 'ignore_qty=').replace(/base_qty=/g, 'qty=').replace(/actual_cost=/g, 'ignore_cost=').replace(/base_actual_cost=/g, 'actual_cost='),
                        dataType: 'json',
                    })
                    .done(function(res) {
                        if (res.success) {
                            toast(res.message || 'Items received successfully');
                            $('#modal-receive-po').modal('hide');
                            loadTally();
                            location.reload();
                        } else {
                            toast(res.message || 'Error processing receipt', 'error');
                        }
                    })
                    .fail(function(xhr) {
                        var errors = xhr.responseJSON && xhr.responseJSON.errors ?
                            Object.values(xhr.responseJSON.errors).flat().join(' ') :
                            (xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message :
                                'Request failed');
                        toast(errors, 'error');
                    })
                    .always(function() {
                        $('#btn-submit-receive').prop('disabled', false).html(
                            '<i class="mdi mdi-check mr-1"></i>Confirm Receipt');
                    });
            });

            // ─── Security helper: HTML escaping ──────────────────────────────────────
            window.escHtml = function(str) {
                if (str === null || str === undefined) return '';
                return String(str)
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#039;');
            }

            // ─── Packaging Helpers ───────────────────────────────────────────────────
            window.calculateReqBaseQty = function(index) {
                var row = $(`.req-item-row[data-index="${index}"]`);
                var qty = parseInt(row.find('.req-qty-input').val()) || 0;
                var $pkg = row.find('.req-packaging-select option:selected');
                var factor = parseFloat($pkg.data('qty')) || 1;
                var baseQty = qty * factor;
                row.find('.req-base-qty-hidden').val(baseQty);

                var baseUnit = row.find('.req-product-select option:selected').data('base-unit') || 'units';
                if (factor > 1 && qty > 0) {
                    row.find('.req-base-qty-hint').text(`= ${baseQty} ${baseUnit}`);
                } else {
                    row.find('.req-base-qty-hint').text('');
                }
            };

            window.calculateBatchBaseQty = function() {
                var qty = parseInt($('#batch-qty').val()) || 0;
                var $pkg = $('#batch-packaging option:selected');
                var factor = parseFloat($pkg.data('qty')) || 1;
                var baseQty = qty * factor;
                $('#batch-base-qty-hidden').val(baseQty);

                var baseUnit = $('#batch-product option:selected').data('base-unit') || 'units';
                
                var pkgText = $pkg.text().trim() || 'packaging unit';
                var rawPkgName = pkgText.split('(')[0].trim();
                var labelStr = rawPkgName;
                if (factor > 1) {
                    labelStr = rawPkgName + ' ~ ' + factor + ' ' + baseUnit;
                } else if (rawPkgName === 'Base Unit' || rawPkgName === 'packaging unit') {
                    labelStr = baseUnit;
                }

                if ($('#tally_is_donation').is(':checked')) {
                    $('#batch-cost-price-label').html('Cost Price (per ' + labelStr + ') <span class="badge badge-success ml-1"><i class="mdi mdi-gift-outline mr-1"></i>Donation (₦0.00)</span>');
                } else {
                    $('#batch-cost-price-label').html('Cost Price (per ' + labelStr + ') <span class="text-danger">*</span>');
                }
                if (factor > 1 && qty > 0) {
                    $('#batch-qty-hint').text(`= ${baseQty} ${baseUnit}`);
                } else {
                    $('#batch-qty-hint').text('');
                }
                updateBatchCostPreview();
            };

            /**
             * Shows a real-time preview of how the entered cost per packaging unit
             * will be converted to a base-unit cost for database storage.
             * Formula: base_unit_cost = cost_entered / packaging.base_unit_qty
             */
            window.updateBatchCostPreview = function() {
                var isDonation = $('#tally_is_donation').is(':checked');
                var rawVal = $('#batch-cost-price').val();
                var costEntered = parseFloat(rawVal) || 0;
                var $pkg = $('#batch-packaging option:selected');
                var factor = parseFloat($pkg.data('qty')) || 1;
                var pkgName = $pkg.text().trim() || 'Base Unit';
                var baseUnit = $('#batch-product option:selected').data('base-unit') || 'unit';
                var $preview = $('#batch-cost-preview');
                var $previewText = $('#batch-cost-preview-text');

                if (isDonation || (rawVal !== '' && costEntered === 0)) {
                    $previewText.html('<i class="mdi mdi-gift-outline text-success mr-1"></i><strong>' + (isDonation ? 'Donation Batch' : 'Zero-Cost Batch') + ':</strong> Cost price is fixed at <strong>₦0.00</strong>');
                    $preview.show();
                    if (typeof window.updateTallyBatchGLPreview === 'function') window.updateTallyBatchGLPreview();
                    return;
                }

                if (costEntered > 0 && factor > 1) {
                    var baseUnitCost = (costEntered / factor).toFixed(4);
                    $previewText.html(
                        '₦' + parseFloat(costEntered).toLocaleString() + ' per <strong>' + pkgName + '</strong> (' + factor + ' ' + baseUnit + 's) → ' +
                        '<strong>₦' + parseFloat(baseUnitCost).toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 4}) + '</strong> per ' + baseUnit + ' (saved in DB)'
                    );
                    $preview.show();
                } else if (costEntered > 0) {
                    $previewText.html('₦' + parseFloat(costEntered).toLocaleString(undefined, {minimumFractionDigits: 2}) + ' per ' + baseUnit + ' — stored as-is (base unit selected)');
                    $preview.show();
                } else {
                    $preview.hide();
                }
                if (typeof window.updateTallyBatchGLPreview === 'function') window.updateTallyBatchGLPreview();
            };

            window.loadProductPackaging = function(productId, baseUnit, $pkgSelect) {
                if (!$pkgSelect || $pkgSelect.length === 0) return;

                $pkgSelect.empty();

                // Add the Base Unit option first
                var baseLabel = `Base Unit (${baseUnit || 'Piece'})`;
                var $baseOpt = $('<option>', {
                    value: '',
                    text: baseLabel
                }).attr('data-qty', 1).prop('selected', true);

                $pkgSelect.append($baseOpt);
                $pkgSelect.trigger('change');

                if (!productId || productId === 'undefined' || productId === 'null' || isNaN(productId)) return;

                $.get(wbRoute('products.packagings', '/products/:id/packagings').replace(':id', productId))
                    .done(function(res) {
                        if (res.packagings && res.packagings.length) {
                            $.each(res.packagings, function(_, p) {
                                var $opt = $('<option>', {
                                    value: p.id,
                                    text: `${p.name} (${p.base_unit_qty})`
                                }).attr('data-qty', p.base_unit_qty);
                                $pkgSelect.append($opt);
                            });
                            $pkgSelect.trigger('change');
                        }

                        // Populate Cost Price default if field exists
                        if (res.price) {
                            // Prefer pr_buy_price (purchase cost) → fall back to current_sale_price
                            var defaultPrice = parseFloat(res.price.pr_buy_price || res.price.current_sale_price || 0);

                            // Check if we are in Manual Batch modal
                            var $manualCost = $('#batch-cost-price');
                            if ($manualCost.length && $pkgSelect.closest('#form-add-batch').length) {
                                if (!$('#tally_is_donation').is(':checked')) {
                                    $manualCost.val(defaultPrice.toFixed(2));
                                } else {
                                    $manualCost.val('0.00');
                                }
                                if (typeof window.updateTallyBatchGLPreview === 'function') {
                                    window.updateTallyBatchGLPreview();
                                }
                            }

                            // Check if we are in PO row
                            var $poRow = $pkgSelect.closest('.po-item-row');
                            if ($poRow.length) {
                                var $costInput = $poRow.find('.po-cost-input');
                                if ($costInput.length && !$costInput.val()) {
                                    $costInput.val(defaultPrice.toFixed(2));
                                }
                            }
                        }
                    });
            };

            window.calculateDmgBaseQty = function() {
                var qty = parseInt($('#damage-qty').val()) || 0;
                var $pkg = $('#dmg-packaging option:selected');
                var factor = parseFloat($pkg.data('qty')) || 1;
                var baseQty = qty * factor;
                $('#dmg-base-qty-hidden').val(baseQty);

                var baseUnit = dmgSelectedBatch ? dmgSelectedBatch.base_unit_name : 'Piece';
                if (factor > 1 && qty > 0) {
                    $('#dmg-qty-hint').text(`= ${baseQty} ${baseUnit}`);
                } else {
                    $('#dmg-qty-hint').text('');
                }
                if (typeof window.updateDamageGLPreview === 'function') window.updateDamageGLPreview();
            };

            window.calculatePoBaseQty = function(index) {
                var $row = $(`.po-item-row[data-index="${index}"]`);
                var $pkgSelect = $row.find('.po-packaging-select');
                var qty = parseFloat($row.find('.po-qty-input').val()) || 0;
                var $costInput = $row.find('.po-cost-input');
                var cost = parseFloat($costInput.val()) || 0;
                var $pkgOpt = $pkgSelect.find('option:selected');
                var factor = parseFloat($pkgOpt.data('qty')) || 1;
                var prevFactor = parseFloat($pkgSelect.data('prev-factor')) || 1;
                var baseUnit = $row.find('.po-product-select option:selected').data('base-unit') || 'Piece';

                // Scale cost if factor changed
                if (window.event && window.event.type === 'change' && $(window.event.target).hasClass('po-packaging-select')) {
                    if (cost > 0) {
                        cost = (cost / prevFactor) * factor;
                        $costInput.val(parseFloat(cost.toFixed(4)));
                    }
                }
                $pkgSelect.data('prev-factor', factor);

                var baseQty = qty * factor;
                var baseCost = factor > 0 ? (cost / factor) : cost;

                $row.find('.po-base-qty-hidden').val(baseQty);
                $row.find('.po-base-cost-hidden').val(baseCost);

                if (factor > 1) {
                    $row.find('.po-base-qty-hint').text(`= ${baseQty} ${baseUnit}`);
                } else {
                    $row.find('.po-base-qty-hint').text('');
                }
            }

            window.calculateReqBaseQty = function(index) {
                var $row = $(`.req-item-row[data-index="${index}"]`);
                var qty = parseFloat($row.find('.req-qty-input').val()) || 0;
                var $pkgOpt = $row.find('.req-packaging-select option:selected');
                var factor = parseFloat($pkgOpt.data('qty')) || 1;

                var baseQty = qty * factor;
                $row.find('.req-base-qty-hidden').val(baseQty);

                if (factor > 1) {
                    $row.find('.req-base-qty-hint').text(`= ${baseQty} base units`);
                } else {
                    $row.find('.req-base-qty-hint').text('');
                }
            }

            window.calculateAdjBaseQty = function() {
                var qty = parseFloat($('#adj-qty').val()) || 0;
                var $pkgOpt = $('#adj-packaging option:selected');
                var factor = parseFloat($pkgOpt.data('qty')) || 1;
                var currentStock = adjSelectedBatch ? adjSelectedBatch.current_qty : 0;
                var baseUnit = adjSelectedBatch ? adjSelectedBatch.base_unit_name : 'units';

                var baseQty = qty * factor;
                $('#adj-base-qty-hidden').val(baseQty);

                if (adjSelectedType === 'subtract' && baseQty > currentStock) {
                    $('#adj-qty-hint').html(`<span class="text-danger">Exceeds available stock (${currentStock} ${baseUnit})</span>`);
                    $('#btn-apply-adjustment').prop('disabled', true);
                } else {
                    if (factor > 1 && qty > 0) {
                        $('#adj-qty-hint').text(`= ${baseQty} ${baseUnit}`);
                    } else {
                        $('#adj-qty-hint').text('');
                    }
                    if (adjSelectedType && qty > 0) $('#btn-apply-adjustment').prop('disabled', false);
                }
                if (typeof window.updateAdjGLPreview === 'function') window.updateAdjGLPreview();
                if (typeof checkAdjFormReady === 'function') checkAdjFormReady();
            };

            window.updateRecBaseQty = function(index, remaining) {
                var $row = $(`.receive-item-row[data-index="${index}"]`);
                var $pkgSelect = $row.find('.rec-packaging-select');
                var qty = parseFloat($row.find('.rec-qty-input').val()) || 0;
                var $costInput = $row.find('.rec-cost-input');
                var cost = parseFloat($costInput.val()) || 0;
                var $pkgOpt = $pkgSelect.find('option:selected');
                var factor = parseFloat($pkgOpt.data('qty')) || 1;
                var prevFactor = parseFloat($pkgSelect.data('prev-factor')) || 1;

                // Scale cost if factor changed
                if (window.event && window.event.type === 'change' && $(window.event.target).hasClass('rec-packaging-select')) {
                    if (cost > 0) {
                        cost = (cost / prevFactor) * factor;
                        $costInput.val(parseFloat(cost.toFixed(4)));
                    }
                }
                $pkgSelect.data('prev-factor', factor);

                var baseQty = qty * factor;
                var baseCost = factor > 0 ? (cost / factor) : cost;

                $row.find('.rec-base-qty-hidden').val(baseQty);
                $row.find('.rec-base-cost-hidden').val(baseCost);

                if (baseQty > remaining) {
                    $row.find('.rec-base-qty-hint').html(`<span class="text-danger">Exceeds remaining (${remaining})</span>`);
                    $('#btn-submit-receive').prop('disabled', true);
                } else {
                    $row.find('.rec-base-qty-hint').text(factor > 1 ? `= ${baseQty} pieces` : '');
                    $('#btn-submit-receive').prop('disabled', false);
                }
            }

            // ─── CSRF for all AJAX ────────────────────────────────────────────────────
            $.ajaxSetup({
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                }
            });

            // ─── Select2 initialization ───────────────────────────────────────────────
            function initSelect2InModal(modalId) {
                var $modal = $('#' + modalId);
                $modal.find('select').not('.req-packaging-select, .po-packaging-select, .rec-packaging-select, #batch-packaging, #adj-packaging, #dmg-packaging').each(function() {
                    var $sel = $(this);
                    if ($sel.hasClass('select2-hidden-accessible')) $sel.select2('destroy');
                    $sel.select2({
                        dropdownParent: $modal,
                        width: '100%',
                        placeholder: $sel.find('option:first').text() || 'Select…',
                    });
                });
            }

            // Init select2 on all page-level selects (filter bar)
            (function initPageSelects() {
                if (!$.fn.select2) return;
                $('#filter-store, #filter-product').each(function() {
                    var $sel = $(this);
                    if ($sel.hasClass('select2-hidden-accessible')) $sel.select2('destroy');
                    $sel.select2({
                        width: '100%',
                        placeholder: $sel.find('option:first').text() || 'Select…',
                    });
                    // Bind change event after select2 init (select2 fires 'change' too)
                    $sel.on('change.select2', function() {
                        if (this.id === 'filter-store') {
                            currentStoreId = $(this).val();
                        }
                    });
                });
            }());

            // Re-init select2 when modals open
            $('#modal-new-req').on('shown.bs.modal', function() { initSelect2InModal('modal-new-req'); });
            $('#modal-add-batch').on('shown.bs.modal', function() { initSelect2InModal('modal-add-batch'); });
            $('#modal-new-po').on('shown.bs.modal', function() { initSelect2InModal('modal-new-po'); });
            $('#modal-adjust-stock').on('shown.bs.modal', function() {
                initSelect2InModal('modal-adjust-stock');
            });

            // ─── MODAL 6: Adjust Stock ────────────────────────────────────────────────
            var adjSelectedBatch = null;
            var adjSelectedType  = null;

            // Open modal from toolbar button
            $('#tb-adjust-stock').on('click', function() {
                if (!currentStoreId) {
                    toast('Please select a store first', 'warning');
                    return;
                }
                // Reset modal state
                adjSelectedBatch = null;
                adjSelectedType  = null;
                $('#adj-step-1').show();
                $('#adj-step-2').hide();
                $('#btn-apply-adjustment').hide().prop('disabled', true);
                $('#adj-batch-list').html('<div class="text-center text-muted py-4" style="font-size:.85rem;"><i class="mdi mdi-package-variant d-block mb-1" style="font-size:2rem;opacity:.35;"></i>Click "Load Batches" to view available batches</div>');

                // Pre-fill product if product axis is active and one is selected
                var productAxis = (currentAxis === 'product');
                var selectedProduct = $('#filter-product').val();
                if (productAxis && selectedProduct) {
                    $('#adj-product-filter').val(selectedProduct);
                } else {
                    $('#adj-product-filter').val('');
                }
                $('#modal-adjust-stock').modal('show');
            });

            // Load batches button
            $('#adj-load-batches').on('click', function() {
                if (!currentStoreId) {
                    toast('No store selected', 'warning');
                    return;
                }
                var $btn = $(this).prop('disabled', true).html('<span class="spinner-border spinner-border-sm"></span> Loading…');
                var productId = $('#adj-product-filter').val();

                var params = { store_id: currentStoreId };
                if (productId) params.product_id = productId;

                $.get(wbRoute('inventory.store-workbench.store-batches', '/inventory/store-workbench/ajax/store-batches'), params)
                    .done(function(res) {
                        if (!res.success || !res.batches.length) {
                            $('#adj-batch-list').html('<div class="alert alert-info mb-0">No active batches found for this store.</div>');
                            return;
                        }
                        renderAdjBatchList(res.batches);
                    })
                    .fail(function() {
                        $('#adj-batch-list').html('<div class="alert alert-danger mb-0">Failed to load batches.</div>');
                    })
                    .always(function() {
                        $btn.prop('disabled', false).html('<i class="mdi mdi-refresh mr-1"></i>Load Batches');
                    });
            });

            function renderAdjBatchList(batches) {
                var html = '';
                $.each(batches, function(i, b) {
                    var expiryHtml = '';
                    if (b.is_expired) {
                        expiryHtml = '<span class="adj-expiry-warn ml-2"><i class="mdi mdi-alert"></i> Expired</span>';
                    } else if (b.is_expiring_soon) {
                        expiryHtml = '<span class="adj-expiry-warn ml-2" style="color:#f59e0b;"><i class="mdi mdi-clock-alert"></i> Expiring soon</span>';
                    }
                    var expiryLabel = b.expiry_date ? b.expiry_label : 'No expiry';
                    var productCode = b.product_code ? ' <span class="text-muted">(' + escHtml(b.product_code) + ')</span>' : '';
                    html += '<div class="adj-batch-card" data-batch-id="' + b.id + '" data-batch=\'' + JSON.stringify(b).replace(/'/g, '&#39;') + '\'>' +
                        '<div>' +
                            '<div class="adj-batch-name">' + escHtml(b.product_name) + productCode + '</div>' +
                            '<div class="adj-batch-meta">Batch: <strong>' + escHtml(b.batch_number) + '</strong> · Expiry: ' + escHtml(expiryLabel) + expiryHtml + '</div>' +
                        '</div>' +
                        '<div class="text-right">' +
                            '<div class="adj-batch-qty">' + b.current_qty + '</div>' +
                            '<div class="adj-batch-meta">in stock</div>' +
                        '</div>' +
                    '</div>';
                });
                $('#adj-batch-list').html(html);
            }

            // Batch card click → go to step 2
            $(document).on('click', '.adj-batch-card', function() {
                var batchData = $(this).data('batch');
                if (!batchData) return; // Ignore if not a real batch card (e.g. return item cards)

                if (typeof batchData === 'string') {
                    try { batchData = JSON.parse(batchData); } catch(e) { return; }
                }
                adjSelectedBatch = batchData;
                adjSelectedType  = null;

                // Reset adjustment form
                $('#adj-type-add').prop('checked', false);
                $('#adj-type-subtract').prop('checked', false);
                $('.adjustment-type-btn').removeClass('selected');
                $('#adj-qty').val(1).attr('max', 99999);
                $('#adj-qty-hint').text('');
                $('#adj-reason').val('');
                $('#adj-notes').val('');
                $('#btn-apply-adjustment').prop('disabled', true);

                // Load packaging for this product
                if (batchData && batchData.product_id) {
                    loadProductPackaging(batchData.product_id, batchData.base_unit_name, $('#adj-packaging'));
                }

                // Set hidden batch id
                $('#adj-batch-id').val(batchData.id);

                // Render batch info panel
                var expiryLine = batchData.expiry_date ? batchData.expiry_label : 'No expiry';
                $('#adj-batch-info-panel').html(
                    '<div class="adj-batch-info">' +
                        '<div class="info-row"><span class="info-label">Product</span><span class="info-value">' + escHtml(batchData.product_name) + '</span></div>' +
                        '<div class="info-row"><span class="info-label">Batch #</span><span class="info-value">' + escHtml(batchData.batch_number) + '</span></div>' +
                        '<div class="info-row"><span class="info-label">Current Stock</span><span class="info-value text-success">' + batchData.current_qty + '</span></div>' +
                        '<div class="info-row"><span class="info-label">Expiry</span><span class="info-value">' + escHtml(expiryLine) + '</span></div>' +
                    '</div>'
                );

                $('#adj-qty-hint').text('Max for subtract: ' + batchData.current_qty);
                $('#adj-step-1').hide();
                $('#adj-step-2').show();
                $('#btn-apply-adjustment').show().prop('disabled', true);

                // Re-init select2 for reason select inside modal
                var $reason = $('#adj-reason');
                if ($.fn.select2) {
                    if ($reason.hasClass('select2-hidden-accessible')) $reason.select2('destroy');
                    $reason.select2({ dropdownParent: $('#modal-adjust-stock'), width: '100%', placeholder: '— Select reason —' });
                }
            });

            // Back button → return to batch list
            $('#adj-back-btn').on('click', function() {
                adjSelectedBatch = null;
                $('#adj-step-2').hide();
                $('#adj-step-1').show();
                $('#btn-apply-adjustment').hide().prop('disabled', true);
            });

            // Adjustment type buttons
            window.adjSelectType = function(type) {
                adjSelectedType = type;
                $('.adjustment-type-btn').removeClass('selected');
                $('#adj-btn-' + type).addClass('selected');
                $('#adj-type-' + type).prop('checked', true);

                if (type === 'subtract' && adjSelectedBatch) {
                    $('#adj-qty').attr('max', adjSelectedBatch.current_qty);
                } else {
                    $('#adj-qty').attr('max', 99999);
                }
                calculateAdjBaseQty();
            };

            // Enable submit when reason is filled
            $('#adj-reason').on('change', checkAdjFormReady);
            $('#adj-qty').on('input', checkAdjFormReady);

            function checkAdjFormReady() {
                var typeOk = !!adjSelectedType;
                var qtyOk  = parseInt($('#adj-qty').val()) > 0;
                var reasonOk = !!$('#adj-reason').val();

                // Also check if subtract exceeds stock (already handled in calculateAdjBaseQty but good to be sure)
                var factor = parseFloat($('#adj-packaging option:selected').data('qty')) || 1;
                var baseQty = (parseInt($('#adj-qty').val()) || 0) * factor;
                var stockOk = true;
                if (adjSelectedType === 'subtract' && adjSelectedBatch && baseQty > adjSelectedBatch.current_qty) {
                    stockOk = false;
                }

                $('#btn-apply-adjustment').prop('disabled', !(typeOk && qtyOk && reasonOk && stockOk));
            }

            // Submit adjustment
            $('#btn-apply-adjustment').on('click', function() {
                if (!adjSelectedBatch) return;
                var $btn = $(this).prop('disabled', true).html('<span class="spinner-border spinner-border-sm"></span> Applying…');

                $.ajax({
                    url: wbUrl('inventory/store-workbench/batch/' + adjSelectedBatch.id + '/adjust'),
                    method: 'POST',
                    data: {
                        _token: $('meta[name="csrf-token"]').attr('content'),
                        adjustment_type: adjSelectedType,
                        qty: $('#adj-base-qty-hidden').val(),
                        reason: $('#adj-reason').val(),
                        notes: $('#adj-notes').val(),
                    },
                    dataType: 'json',
                })
                .done(function(res) {
                    if (res.success) {
                        toast(res.message || 'Stock adjusted successfully');
                        $('#modal-adjust-stock').modal('hide');
                        loadTally();
                    } else {
                        toast(res.message || 'Adjustment failed', 'error');
                        $btn.prop('disabled', false).html('<i class="mdi mdi-check mr-1"></i>Apply Adjustment');
                    }
                })
                .fail(function(xhr) {
                    var msg = window.formatXhrError(xhr, 'Adjustment failed');
                    toast(msg, 'error');
                })
                .always(function() {
                    $btn.prop('disabled', false).html('<i class="mdi mdi-check mr-1"></i>Apply Adjustment');
                });
            });

            // ─── Re-enable apply btn label when modal hides ───────────────────────────
            $('#modal-adjust-stock').on('hidden.bs.modal', function() {
                $('#btn-apply-adjustment').html('<i class="mdi mdi-check mr-1"></i>Apply Adjustment');
            });





        // Keep in sync when the store filter changes
        $('#filter-store').on('change', function() {
            currentStoreId = parseInt($(this).val(), 10) || null;
        });

        // ─── Toolbar triggers ────────────────────────────────────────────────────
        $('#tb-record-damage').on('click', function() {
            $('#damage-store-id').val(currentStoreId);
            $('#form-record-damage')[0].reset();
            $('#dmg-step-1').show();
            $('#dmg-step-2').hide();
            $('#btn-submit-damage').hide();
            $('#modal-record-damage').modal('show');
        });

        $('#tb-return-req').on('click', function() {
            $('#form-return-req')[0].reset();
            $('#ret-step-1').show();
            $('#ret-step-2, #ret-step-3').hide();
            $('#btn-submit-ret-req').hide();
            $('#modal-return-req').modal('show');
        });

        $('#tb-return-po').on('click', function() {
            $('#form-return-po')[0].reset();
            $('#ret-po-step-1').show();
            $('#ret-po-step-2, #ret-po-step-3').hide();
            $('#btn-submit-ret-po').hide();
            $('#modal-return-po').modal('show');
        });

        // ─── Tally row action triggers ──────────────────────────────────────────
        $(document).on('click', '.btn-row-damage', function(e) {
            e.preventDefault();
            var pid = $(this).data('pid');
            var pname = $(this).data('pname');
            var bid = $(this).data('bid');
            var bnum = $(this).data('bnum');

            $('#damage-store-id').val(currentStoreId);
            $('#form-record-damage')[0].reset();

            // Set step 1 search value
            if ($('#dmg-product-filter').hasClass('select2-hidden-accessible')) {
                $('#dmg-product-filter').val(pid).trigger('change');
            } else {
                $('#dmg-product-filter').val(pid);
            }

            $('#dmg-step-1').show();
            $('#dmg-step-2').hide();
            $('#btn-submit-damage').hide();
            $('#modal-record-damage').modal('show');

            // Auto-load batches and try to find the specific one
            if (pid) {
                $('#dmg-load-batches').trigger('click');
                // We'll need a delay or a callback to select the specific batch card
                var checkInterval = setInterval(function() {
                    var $card = $('.dmg-batch-card').filter(function() {
                        var b = $(this).data('batch');
                        return b && b.id == bid;
                    });
                    if ($card.length > 0) {
                        $card.trigger('click');
                        clearInterval(checkInterval);
                    }
                }, 100);
                setTimeout(function(){ clearInterval(checkInterval); }, 2000);
            }
        });

        $(document).on('click', '.btn-row-return', function(e) {
            e.preventDefault();
            var reqId = $(this).data('req-id');
            var reqNum = $(this).data('req-num');
            var pid = $(this).data('pid');
            var bid = $(this).data('bid');

            $('#form-return-req')[0].reset();
            $('#ret-step-1').show();
            $('#ret-step-2, #ret-step-3').hide();
            $('#btn-submit-ret-req').hide();
            $('#modal-return-req').modal('show');

            // Search for the specific requisition
            var q = reqNum ? reqNum.replace('Requisition #', '').trim() : '';
            $('#ret-search-input').val(q);
            $('#ret-btn-search').trigger('click');

            // Auto-select logic...
            var checkInterval = setInterval(function() {
                var $row = $('.ret-req-choice').filter(function() {
                    var r = $(this).data('req');
                    return r && r.id == reqId;
                });
                if ($row.length > 0) {
                    $row.trigger('click');
                    clearInterval(checkInterval);

                    var itemInterval = setInterval(function() {
                        var $item = $('.ret-item-card').filter(function() {
                            var it = $(this).data('item');
                            return it && it.product_id == pid;
                        });
                        if ($item.length > 0) {
                            $item.trigger('click');
                            clearInterval(itemInterval);

                            var batchInterval = setInterval(function() {
                                if ($('#ret-batch-select option[value="' + bid + '"]').length > 0) {
                                    $('#ret-batch-select').val(bid).trigger('change');
                                    clearInterval(batchInterval);
                                }
                            }, 100);
                            setTimeout(function(){ clearInterval(batchInterval); }, 2000);
                        }
                    }, 100);
                    setTimeout(function(){ clearInterval(itemInterval); }, 2000);
                }
            }, 100);
            setTimeout(function(){ clearInterval(checkInterval); }, 2000);
        });

        $(document).on('click', '.btn-row-po-return', function(e) {
            e.preventDefault();
            var poId = $(this).data('po-id');
            var poNum = $(this).data('po-num');
            var pid = $(this).data('pid');
            var bid = $(this).data('bid');

            $('#form-return-po')[0].reset();
            $('#ret-po-step-1').show();
            $('#ret-po-step-2, #ret-po-step-3').hide();
            $('#btn-submit-ret-po').hide();
            $('#modal-return-po').modal('show');

            $('#ret-po-search-input').val(poNum || '');
            $('#ret-po-btn-search').trigger('click');

            var checkInterval = setInterval(function() {
                var $row = $('.ret-po-choice').filter(function() {
                    var r = $(this).data('po');
                    return r && r.id == poId;
                });
                if ($row.length > 0) {
                    $row.trigger('click');
                    clearInterval(checkInterval);

                    var itemInterval = setInterval(function() {
                        var $item = $('.ret-po-item-card').filter(function() {
                            var it = $(this).data('item');
                            return it && it.product_id == pid;
                        });
                        if ($item.length > 0) {
                            $item.trigger('click');
                            clearInterval(itemInterval);

                            var batchInterval = setInterval(function() {
                                if ($('#ret-po-batch-select option[value="' + bid + '"]').length > 0) {
                                    $('#ret-po-batch-select').val(bid).trigger('change');
                                    clearInterval(batchInterval);
                                }
                            }, 100);
                            setTimeout(function(){ clearInterval(batchInterval); }, 2000);
                        }
                    }, 100);
                    setTimeout(function(){ clearInterval(itemInterval); }, 2000);
                }
            }, 100);
            setTimeout(function(){ clearInterval(checkInterval); }, 2000);
        });

        // ─── Modal Filters ──────────────────────────────────────────────────────
        $(document).on('click', '.filter-pill', function() {
            var $p = $(this);
            $p.siblings().removeClass('active');
            $p.addClass('active');

            // Find parent and trigger related search
            var parentId = $p.parent().attr('id');
            if (parentId && parentId.indexOf('ret-filter') === 0) {
                $('#ret-btn-search').trigger('click');
            } else if (parentId && parentId.indexOf('ret-po-filter') === 0) {
                $('#ret-po-btn-search').trigger('click');
            } else if (parentId && parentId.indexOf('dmg-filter') === 0) {
                $('#dmg-load-batches').trigger('click');
            }
        });

        // ─── Modal 7: Record Store Damage ────────────────────────────────────────

        var dmgSelectedBatch = null;

        // Step 1: Search & Load Batches
        if ($.fn.select2) {
            $('#dmg-product-filter').select2({
                dropdownParent: $('#modal-record-damage'),
                width: '100%',
                placeholder: '— Search product —'
            });
        }

        function renderDmgBatches(batches, showProductName = false) {
            var $container = $('#dmg-batch-list');
            if (!batches || !batches.length) {
                $container.html('<div class="alert alert-info py-2" style="font-size:0.8rem;"><i class="mdi mdi-information-outline mr-1"></i>No active batches found.</div>');
                return;
            }

            var html = '<div class="row g-2">';
            batches.forEach(function(b) {
                var expiry = b.expiry_date ? b.expiry_date : 'No Expiry';
                html += `
                    <div class="col-md-6">
                        <div class="adj-batch-card dmg-batch-card" data-batch='${JSON.stringify(b)}'>
                            <div class="d-flex justify-content-between align-items-start mb-1">
                                <span class="batch-num">#${escHtml(b.batch_number || 'N/A')}</span>
                                <span class="badge ${b.current_qty > 0 ? 'bg-soft-success text-success' : 'bg-soft-danger text-danger'}">
                                    ${b.current_qty} in stock
                                </span>
                            </div>
                            ${showProductName ? `<div class="font-weight-600 small mb-1 text-truncate" title="${escHtml(b.product_name)}">${escHtml(b.product_name)}</div>` : ''}
                            <div class="batch-meta">Exp: ${escHtml(expiry)}</div>
                            <div class="batch-meta">Cost: ₦${parseFloat(b.unit_cost || 0).toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2})}</div>
                        </div>
                    </div>`;
            });
            html += '</div>';
            $container.html(html);
        }

        function loadRecentDmgBatches() {
            var status = $('#dmg-filter-status .filter-pill.active').data('value') || 'recent';
            $('#dmg-batch-list').html('<div class="text-center py-4"><span class="spinner-border spinner-border-sm"></span> Loading recent activity…</div>');
            $.getJSON(wbRoute('inventory.store-damages.get-recent-batches', '/inventory/store-damages/ajax/get-recent-batches'), {
                store_id: currentStoreId,
                status: status
            }, function(res) {
                renderDmgBatches(res.batches, true);
            });
        }

        $('#dmg-load-batches').on('click', function() {
            var pid = $('#dmg-product-filter').val();
            if (!pid) return loadRecentDmgBatches();

            $('#dmg-batch-list').html('<div class="text-center py-4"><span class="spinner-border spinner-border-sm"></span> Loading…</div>');
            $.getJSON(wbRoute('inventory.store-damages.get-batches', '/inventory/store-damages/ajax/get-batches'), {
                product_id: pid,
                store_id: currentStoreId,
            }, function(r) {
                renderDmgBatches(r.batches, false);
            });
        });

        $('#modal-record-damage').on('shown.bs.modal', function() {
            $('#dmg-product-filter').select2('open');
            var currentProductId = (currentAxis === 'product') ? $('#filter-product').val() : null;
            var $dmgProductFilter = $('#dmg-product-filter');

            if (currentProductId && !$dmgProductFilter.val()) {
                $dmgProductFilter.val(currentProductId).trigger('change');
                setTimeout(function() {
                    $('#dmg-load-batches').trigger('click');
                }, 100);
            } else if (!$dmgProductFilter.val()) {
                loadRecentDmgBatches();
            }
        });

        $(document).on('click', '.dmg-batch-card', function() {
            var b = $(this).data('batch');
            if (typeof b === 'string') b = JSON.parse(b);
            dmgSelectedBatch = b;

            $('#damage-batch-id').val(b.id);
            $('#damage-product-id').val(b.product_id);
            $('#damage-unit-cost').val(b.unit_cost || 0);
            $('#damage-qty').attr('max', b.current_qty).val(1);

            loadProductPackaging(b.product_id, b.base_unit_name, $('#dmg-packaging'));
            setTimeout(calculateDmgBaseQty, 200);

            $('#dmg-batch-info-panel').html(`
                <div class="info-row"><span class="info-label">Product</span><span class="info-value">${escHtml(b.product_name)}</span></div>
                <div class="info-row"><span class="info-label">Batch</span><span class="info-value">#${escHtml(b.batch_number)}</span></div>
                <div class="info-row"><span class="info-label">Available</span><span class="info-value text-success">${b.current_qty}</span></div>
            `);

            $('#dmg-step-1').hide();
            $('#dmg-step-2').fadeIn();
            $('#btn-submit-damage').show().prop('disabled', false);
        });

        $('#dmg-back-btn').on('click', function() {
            $('#dmg-step-2').hide();
            $('#dmg-step-1').fadeIn();
            $('#btn-submit-damage').hide();
        });

        $('#btn-submit-damage').on('click', function() {
            $('#form-record-damage').submit();
        });

        $('#form-record-damage').on('submit', function(e) {
            e.preventDefault();
            var $btn = $('#btn-submit-damage').prop('disabled', true).html('<span class="spinner-border spinner-border-sm"></span> Saving…');

            var data = $(this).serializeArray();
            // Replace qty_damaged with the base quantity (the system expects base units)
            for (var i = 0; i < data.length; i++) {
                if (data[i].name === 'qty_damaged') {
                    data[i].value = $('#dmg-base-qty-hidden').val();
                }
            }

            $.ajax({
                url: wbRoute('inventory.store-damages.store', '/inventory/store-damages'),
                method: 'POST',
                data: data,
                dataType: 'json',
            })
            .done(function(r) {
                if (r.success) {
                    toastSuccess(r.message || 'Damage recorded');
                    $('#modal-record-damage').modal('hide');
                    loadTally();
                } else {
                    toastError(r.message || 'Failed to record damage');
                    $btn.prop('disabled', false).html('<i class="mdi mdi-check mr-1"></i>Record Damage');
                }
            })
            .fail(function(xhr) {
                var msg = window.formatXhrError(xhr, 'Failed to record damage');
                toastError(msg);
            })
            .always(function() {
                $btn.prop('disabled', false).html('<i class="mdi mdi-check mr-1"></i>Record Damage');
            });
        });

        // ─── Modal 8: Return Requisition Items ───────────────────────────────────

        var retSelectedReq = null;
        var retSelectedItem = null;
        var retSearchTimer;

        $('#ret-search-input').on('input', function() {
            clearTimeout(retSearchTimer);
            var q = $(this).val();
            if (q.length >= 2) {
                retSearchTimer = setTimeout(function() {
                    $('#ret-btn-search').trigger('click');
                }, 400);
            }
        });

        $('#ret-btn-search').on('click', function() {
            var q = $('#ret-search-input').val();
            var involvement = $('#ret-filter-involvement .filter-pill.active').data('value') || 'received';
            var days = $('#ret-filter-date .filter-pill.active').data('value') || 30;
            var currentPid = (currentAxis === 'product') ? $('#filter-product').val() : null;

            var $res = $('#ret-requisition-results').html('<div class="text-center py-4"><span class="spinner-border spinner-border-sm"></span> Loading…</div>');

            $.getJSON(wbRoute('inventory.requisition-returns.search-requisitions', '/inventory/requisition-returns/ajax/search-requisitions'), {
                q: q,
                store_id: currentStoreId,
                product_id: currentPid,
                involvement: involvement,
                days: days
            }, function(r) {
                var html = '';
                if (r.is_fallback) {
                    html += '<div class="alert alert-info py-2" style="font-size:0.75rem;"><i class="mdi mdi-information-outline mr-1"></i>No requisitions found for this product. Showing all recent activity:</div>';
                }

                if (!r.requisitions || r.requisitions.length === 0) {
                    $res.html('<div class="alert alert-warning py-2" style="font-size:0.8rem;">No requisitions found matching those filters.</div>');
                    return;
                }

                html += '<div class="list-group list-group-flush border rounded">';
                r.requisitions.forEach(function(req) {
                    html += `
                        <a href="javascript:void(0)" class="list-group-item list-group-item-action ret-req-choice" data-req='${JSON.stringify(req)}'>
                            <div class="d-flex justify-content-between">
                                <span class="font-weight-600">${escHtml(req.requisition_number)}</span>
                                <small class="text-muted">${req.fulfilled_at_label}</small>
                            </div>
                            <div class="small text-muted">From: ${escHtml(req.from_store_name)} &rarr; To: ${escHtml(req.to_store_name)} | ${req.items_count} items</div>
                        </a>`;
                });
                html += '</div>';
                $res.html(html);
            });
        });

        $('#modal-return-req').on('shown.bs.modal', function() {
            $('#ret-search-input').focus();
            if (!$('#ret-search-input').val()) {
                $('#ret-btn-search').trigger('click');
            }
        });

        $(document).on('click', '.ret-req-choice', function() {
            var req = $(this).data('req');
            if (typeof req === 'string') req = JSON.parse(req);
            retSelectedReq = req;

            $('#ret-requisition-id-hidden').val(req.id);
            $('#ret-source-store-id').val(req.to_store_id);
            $('#ret-dest-store-id').val(req.from_store_id);

            var hint = `Source: <strong>${escHtml(req.to_store_name)}</strong> (Returning) &rarr; Dest: <strong>${escHtml(req.from_store_name)}</strong> (Receiving)`;
            $('#ret-direction-hint').html(hint);

            // Load items
            var $list = $('#ret-item-list').html('<div class="spinner-border spinner-border-sm"></div>');
            $.getJSON(wbRoute('inventory.requisition-returns.req-items', '/inventory/requisition-returns/ajax/requisition-items'), { requisition_id: req.id }, function(res) {
                var html = '<div class="row g-2">';
                (res.items || []).forEach(function(it) {
                    html += `
                        <div class="col-md-6">
                            <div class="adj-batch-card ret-item-card" data-item='${JSON.stringify(it)}'>
                                <div class="font-weight-600 mb-1">${escHtml(it.product_name)}</div>
                                <div class="d-flex justify-content-between small">
                                    <span>Fulfilled: ${it.fulfilled_qty}</span>
                                    <span class="text-info">Returnable: ${it.returnable_qty}</span>
                                </div>
                            </div>
                        </div>`;
                });
                html += '</div>';
                $list.html(html);
            });

            $('#ret-step-1').hide();
            $('#ret-step-2').fadeIn();
        });

        $(document).on('click', '.ret-item-card', function() {
            var it = $(this).data('item');
            if (typeof it === 'string') it = JSON.parse(it);
            retSelectedItem = it;

            $('#ret-item-id-hidden').val(it.id);
            $('#ret-product-id-hidden').val(it.product_id);
            $('#ret-qty').attr('max', it.returnable_qty).val(1);
            $('#ret-max-qty-hint').text(`Max returnable: ${it.returnable_qty}`);

            $('#ret-item-info-panel').html(`
                <div class="info-row"><span class="info-label">Product</span><span class="info-value">${escHtml(it.product_name)}</span></div>
                <div class="info-row"><span class="info-label">Returnable</span><span class="info-value text-info">${it.returnable_qty}</span></div>
            `);

            // Load batches for this product in the returning store
            var $b = $('#ret-batch-select').html('<option value="">— Auto / FIFO —</option>');
            $.getJSON(wbRoute('inventory.requisition-returns.batches-for-product', '/inventory/requisition-returns/ajax/batches-for-product'), {
                product_id: it.product_id,
                store_id: retSelectedReq.to_store_id, // The store returning the items
            }, function(r) {
                (r.batches || []).forEach(function(batch) {
                    var costFmt = parseFloat(batch.unit_cost || 0).toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
                    var costTxt = parseFloat(batch.unit_cost || 0) === 0 ? 'Donation' : '₦' + costFmt;
                    var expTxt  = batch.expiry_date || 'No Expiry';
                    $b.append(`<option value="${batch.id}">${escHtml(batch.batch_number)} | Qty: ${batch.current_qty} | Cost: ${costTxt} | Exp: ${expTxt}</option>`);
                });
            });

            $('#ret-step-2').hide();
            $('#ret-step-3').fadeIn();
            $('#btn-submit-ret-req').show().prop('disabled', false);
        });

        $('#ret-back-to-search').on('click', function() {
            $('#ret-step-2').hide();
            $('#ret-step-1').fadeIn();
        });

        $('#ret-back-to-items').on('click', function() {
            $('#ret-step-3').hide();
            $('#ret-step-2').fadeIn();
            $('#btn-submit-ret-req').hide();
        });

        $('#btn-submit-ret-req').on('click', function() {
            var $form = $('#form-return-req');
            if (!$form[0].checkValidity()) return $form[0].reportValidity();

            var $btn = $(this).prop('disabled', true).html('<span class="spinner-border spinner-border-sm"></span> Processing…');

            $.ajax({
                url: wbRoute('inventory.requisition-returns.store', '/inventory/requisition-returns'),
                method: 'POST',
                data: $form.serialize(),
                dataType: 'json',
            })
            .done(function(r) {
                if (r.success) {
                    toastSuccess(r.message || 'Return submitted');
                    $('#modal-return-req').modal('hide');
                    loadTally();
                } else {
                    toastError(r.message || 'Failed to submit return');
                }
            })
            .fail(function(xhr) {
                var msg = window.formatXhrError(xhr, 'Failed to submit return');
                toastError(msg);
            })
            .always(function() {
                $btn.prop('disabled', false).html('<i class="mdi mdi-check mr-1"></i>Submit Return');
            });
        });

        // ─── Modal 9: Return PO Items ────────────────────────────────────────────

        var retSelectedPo = null;
        var retSelectedPoItem = null;
        var retPoSearchTimer;

        $('#ret-po-search-input').on('input', function() {
            clearTimeout(retPoSearchTimer);
            var q = $(this).val();
            if (q.length >= 2) {
                retPoSearchTimer = setTimeout(function() {
                    $('#ret-po-btn-search').trigger('click');
                }, 400);
            }
        });

        $('#ret-po-btn-search').on('click', function() {
            var q = $('#ret-po-search-input').val();
            var days = $('#ret-po-filter-date .filter-pill.active').data('value') || 30;
            var currentPid = (currentAxis === 'product') ? $('#filter-product').val() : null;

            var $res = $('#ret-po-results').html('<div class="text-center py-4"><span class="spinner-border spinner-border-sm"></span> Loading…</div>');

            $.getJSON(wbRoute('inventory.po-returns.search-pos', '/inventory/purchase-order-returns/ajax/search-pos'), {
                q: q,
                store_id: currentStoreId,
                product_id: currentPid,
                days: days
            }, function(r) {
                var html = '';
                if (r.is_fallback) {
                    html += '<div class="alert alert-info py-2" style="font-size:0.75rem;"><i class="mdi mdi-information-outline mr-1"></i>No POs found for this product. Showing all recent receipts:</div>';
                }

                if (!r.pos || r.pos.length === 0) {
                    $res.html('<div class="alert alert-warning py-2" style="font-size:0.8rem;">No received purchase orders found.</div>');
                    return;
                }

                html += '<div class="list-group list-group-flush border rounded">';
                r.pos.forEach(function(po) {
                    html += `
                        <a href="javascript:void(0)" class="list-group-item list-group-item-action ret-po-choice" data-po='${JSON.stringify(po)}'>
                            <div class="d-flex justify-content-between">
                                <span class="font-weight-600">${escHtml(po.po_number)}</span>
                                <small class="text-muted">${po.received_at_label}</small>
                            </div>
                            <div class="small text-muted">Supplier: ${escHtml(po.supplier_name)} | ${po.items_count} items</div>
                        </a>`;
                });
                html += '</div>';
                $res.html(html);
            });
        });

        $('#modal-return-po').on('shown.bs.modal', function() {
            $('#ret-po-search-input').focus();
            if (!$('#ret-po-search-input').val()) {
                $('#ret-po-btn-search').trigger('click');
            }
        });

        $(document).on('click', '.ret-po-choice', function() {
            var po = $(this).data('po');
            if (typeof po === 'string') po = JSON.parse(po);
            retSelectedPo = po;

            $('#ret-po-id-hidden').val(po.id);
            $('#ret-po-info-panel').html(`
                <div class="info-row"><span class="info-label">PO Number</span><span class="info-value">${escHtml(po.po_number)}</span></div>
                <div class="info-row"><span class="info-label">Supplier</span><span class="info-value">${escHtml(po.supplier_name)}</span></div>
            `);

            // Load items
            var $list = $('#ret-po-item-list').html('<div class="spinner-border spinner-border-sm"></div>');
            $.getJSON(wbRoute('inventory.po-returns.po-items', '/inventory/purchase-order-returns/ajax/po-items'), { purchase_order_id: po.id }, function(res) {
                var html = '<div class="row g-2">';
                (res.items || []).forEach(function(it) {
                    html += `
                        <div class="col-md-6">
                            <div class="adj-batch-card ret-po-item-card" data-item='${JSON.stringify(it)}'>
                                <div class="font-weight-600 mb-1">${escHtml(it.product_name)}</div>
                                <div class="d-flex justify-content-between small">
                                    <span>Received: ${it.received_qty}</span>
                                    <span class="text-danger">Returnable: ${it.returnable_qty}</span>
                                </div>
                            </div>
                        </div>`;
                });
                html += '</div>';
                $list.html(html);
            });

            $('#ret-po-step-1').hide();
            $('#ret-po-step-2').fadeIn();
        });

        $(document).on('click', '.ret-po-item-card', function() {
            var it = $(this).data('item');
            if (typeof it === 'string') it = JSON.parse(it);
            retSelectedPoItem = it;

            $('#ret-po-item-id-hidden').val(it.id);
            $('#ret-po-product-id-hidden').val(it.product_id);
            $('#ret-po-unit-cost-hidden').val(it.unit_cost);
            $('#ret-po-qty').attr('max', it.returnable_qty).val(1);
            $('#ret-po-max-qty-hint').text(`Max returnable: ${it.returnable_qty}`);

            $('#ret-po-item-info-panel').html(`
                <div class="info-row"><span class="info-label">Product</span><span class="info-value">${escHtml(it.product_name)}</span></div>
                <div class="info-row"><span class="info-label">Received Qty</span><span class="info-value">${it.received_qty}</span></div>
            `);

            // Load batches for this product
            var $b = $('#ret-po-batch-select').html('<option value="">— Auto / FIFO —</option>');
            $.getJSON(wbRoute('inventory.requisition-returns.batches-for-product', '/inventory/requisition-returns/ajax/batches-for-product'), {
                product_id: it.product_id,
                store_id: currentStoreId,
            }, function(r) {
                (r.batches || []).forEach(function(batch) {
                    var costFmt = parseFloat(batch.unit_cost || 0).toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
                    var costTxt = parseFloat(batch.unit_cost || 0) === 0 ? 'Donation' : '₦' + costFmt;
                    var expTxt  = batch.expiry_date || 'No Expiry';
                    $b.append(`<option value="${batch.id}">${escHtml(batch.batch_number)} | Qty: ${batch.current_qty} | Cost: ${costTxt} | Exp: ${expTxt}</option>`);
                });
            });

            $('#ret-po-step-2').hide();
            $('#ret-po-step-3').fadeIn();
            $('#btn-submit-ret-po').show().prop('disabled', false);
        });

        $('#ret-po-back-to-search').on('click', function() {
            $('#ret-po-step-2').hide();
            $('#ret-po-step-1').fadeIn();
        });

        $('#ret-po-back-to-items').on('click', function() {
            $('#ret-po-step-3').hide();
            $('#ret-po-step-2').fadeIn();
            $('#btn-submit-ret-po').hide();
        });

        $('#btn-submit-ret-po').on('click', function() {
            var $form = $('#form-return-po');
            if (!$form[0].checkValidity()) return $form[0].reportValidity();

            var $btn = $(this).prop('disabled', true).html('<span class="spinner-border spinner-border-sm"></span> Processing…');

            $.ajax({
                url: wbRoute('inventory.po-returns.store', '/inventory/purchase-order-returns'),
                method: 'POST',
                data: $form.serialize(),
                dataType: 'json',
            })
            .done(function(r) {
                if (r.success) {
                    toastSuccess(r.message || 'PO Return submitted');
                    $('#modal-return-po').modal('hide');
                    loadTally();
                } else {
                    toastError(r.message || 'Failed to submit PO return');
                    $btn.prop('disabled', false).html('<i class="mdi mdi-check mr-1"></i>Submit Return');
                }
            })
            .fail(function(xhr) {
                var msg = window.formatXhrError(xhr, 'Failed to submit PO return');
                toastError(msg);
            })
            .always(function() {
                $btn.prop('disabled', false).html('<i class="mdi mdi-check mr-1"></i>Submit Return');
            });
        });

        // ─── Pending Panels D & E (damages / req-returns) ───────────────────────

        function renderDamagesPanel(items) {
            var $list = $('#damages-list').empty();
            if (!items || !items.length) {
                $list.html('<div class="text-center text-muted py-4" style="font-size:0.84rem;"><i class="mdi mdi-check-circle-outline d-block mb-1" style="font-size:1.8rem; opacity:.4;"></i>No pending damages</div>');
                return;
            }
            items.forEach(function(d) {
                $list.append(
                    '<div class="po-row">' +
                      '<div>' +
                        '<div class="req-ref">' + (d.product ? d.product.product_name : 'Product #'+d.product_id) + '</div>' +
                        '<div class="req-meta">Type: ' + d.damage_type + ' | Qty: ' + d.qty_damaged + '</div>' +
                      '</div>' +
                      '<div class="d-flex align-items-center gap-2">' +
                        '<span class="status-badge pending">Pending</span>' +
                        '<a href="' + wbUrl('inventory/store-damages') + '" target="_blank" class="btn btn-sm btn-outline-primary" style="border-radius:6px; font-size:0.75rem; padding:4px 10px;">' +
                          '<i class="mdi mdi-check"></i>' +
                        '</a>' +
                      '</div>' +
                    '</div>'
                );
            });
        }

        function renderReqReturnsPanel(items) {
            var $list = $('#req-returns-list').empty();
            if (!items || !items.length) {
                $list.html('<div class="text-center text-muted py-4" style="font-size:0.84rem;"><i class="mdi mdi-check-circle-outline d-block mb-1" style="font-size:1.8rem; opacity:.4;"></i>No pending req returns</div>');
                return;
            }
            items.forEach(function(r) {
                $list.append(
                        '</a>' +
                      '</div>' +
                    '</div>'
                );
            });
        }

        // Extend the existing loadPendingActions to also populate panels D & E
        var _origPendingCb = window.__pendingActionsCb;
        $(document).on('pendingActionsLoaded', function(e, data) {
            if (data && data.counts) {
                $('#badge-damages').text(data.counts.damages || 0);
                $('#badge-req-returns').text(data.counts.req_returns || 0);
                $('#badge-po-returns').text(data.counts.po_returns || 0);
            }
            renderDamagesPanel(data.damages || []);
            renderReqReturnsPanel(data.req_returns || []);
            renderPoReturnsPanel(data.po_returns || []);
        });

        function renderPoReturnsPanel(items) {
            var html = '';
            if (!items || items.length === 0) {
                html = '<div class="text-center text-muted py-4" style="font-size:0.84rem;"><i class="mdi mdi-check-circle-outline d-block mb-1" style="font-size:1.8rem; opacity:.4;"></i>No pending PO returns</div>';
            } else {
                items.forEach(function(it) {
                    html += `
                        <div class="req-row">
                            <div>
                                <div class="req-ref">${escHtml(it.purchase_order ? it.purchase_order.po_number : 'PO#'+it.purchase_order_id)}</div>
                                <div class="req-meta">${escHtml(it.product ? it.product.product_name : 'Item')} ×${it.quantity}</div>
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                <span class="status-badge ${it.status}">${it.status}</span>
                                <a href="${wbUrl('inventory/purchase-order-returns')}" target="_blank" class="btn btn-sm btn-outline-primary" style="border-radius:6px; font-size:0.75rem; padding:4px 10px;">
                                    <i class="mdi mdi-check"></i>
                                </a>
                            </div>
                        </div>`;
                });
            }
            $('#po-returns-list').html(html);
        }

        // Helper toast aliases (in case named differently in outer scope)
        function toastSuccess(msg) {
            if (typeof toast === 'function') toast(msg, 'success');
            else alert(msg);
        }
        function toastError(msg) {
            if (typeof toast === 'function') toast(msg, 'error');
            else alert('Error: ' + msg);
        }

        window.toggleTallyDonation = function(checkbox) {
            var isChecked = $(checkbox).is(':checked');
            var $costInput = $('#batch-cost-price');
            var $supplierLabel = $('#tally-supplier-label');
            var $supplierHint = $('#tally-supplier-hint');
            var $costLabel = $('#batch-cost-price-label');
            var $notes = $('#form-add-batch textarea[name="notes"]');
            var $preview = $('#batch-cost-preview');
            var $previewText = $('#batch-cost-preview-text');

            if (isChecked) {
                // If marked as donation:
                // Set cost price to 0.00 and make it non-required
                $costInput.prop('disabled', false).prop('required', false).val('0.00');
                $costLabel.html('Cost Price (₦) <span class="badge badge-success ml-1"><i class="mdi mdi-gift-outline mr-1"></i>Donation (₦0.00)</span>');
                // Highlight donor in supplier field
                $supplierLabel.html('Donor / Supplier <span class="badge badge-success ml-1"><i class="mdi mdi-gift-outline mr-1"></i>Donor</span>');
                $supplierHint.html('<a href="' + (wbRoute('suppliers.create', '/suppliers/create')) + '" target="_blank">+ Add new donor / supplier</a>');
                // Default notes if empty
                if (!$notes.val().trim()) {
                    $notes.val('Donation batch received');
                }
                // Show preview badge
                $previewText.html('<i class="mdi mdi-gift-outline text-success mr-1"></i><strong>Donation Batch:</strong> Cost price set to <strong>₦0.00</strong>');
                $preview.show();
            } else {
                // Revert donation: cost price is required
                $costInput.prop('required', true);
                if ($costInput.val() === '0.00' || $costInput.val() === '0') {
                    $costInput.val('');
                }
                $costLabel.html('Cost Price (₦) <span class="text-danger">*</span>');
                $supplierLabel.text('Supplier / Donor');
                $supplierHint.html('<a href="' + (wbRoute('suppliers.create', '/suppliers/create')) + '" target="_blank">+ Add new supplier</a>');
                if ($notes.val().trim() === 'Donation batch received') {
                    $notes.val('');
                }
                $preview.hide();
                if (typeof window.updateBatchCostPreview === 'function') {
                    window.updateBatchCostPreview();
                }
            }
            if (typeof window.updateTallyBatchGLPreview === 'function') {
                window.updateTallyBatchGLPreview();
            }
        };

        // ─── Real-Time Double-Entry Journal Previews ─────────────────────────────
        window.updateTallyBatchGLPreview = function() {
            var rawQty = parseFloat($('#batch-qty').val()) || 0;
            var $pkg = $('#batch-packaging option:selected');
            var factor = parseFloat($pkg.data('qty')) || 1;
            var isDonation = $('#tally_is_donation').is(':checked');
            var unitCost = isDonation ? 0 : (parseFloat($('#batch-cost-price').val()) || 0);
            var totalVal = rawQty * unitCost;
            var formatted = '₦' + totalVal.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});

            var acqType = $('input[name="acquisition_type"]:checked').val() || 'credit';
            var supText = $('#tally-batch-supplier option:selected').text().trim();
            if (supText.indexOf('Select') !== -1 || supText === '—') supText = '';

            // Detect store inventory account
            var storeText = ($('#batch-store option:selected').text() || '').toLowerCase();
            var invAccountCode = '1310';
            var invAccountName = 'Inventory - Medical Supplies';
            if (storeText.indexOf('pharmacy') !== -1 || storeText.indexOf('drug') !== -1) {
                invAccountCode = '1300';
                invAccountName = 'Inventory - Pharmacy Stock';
            }

            if (isDonation) {
                $('#preview-dr-acc').text(invAccountCode + ' - ' + invAccountName);
                $('#preview-dr-amt').text('₦0.00');
                $('#preview-cr-acc').text('No Financial Payable (Donation / Grant Stock)');
                $('#preview-cr-amt').text('₦0.00');
                $('#preview-explanation').text('Donation / free program stock logged at ₦0.00. Increases physical inventory count without creating a supplier liability or cash outflow.');
            } else if (acqType === 'credit') {
                $('#preview-dr-acc').text(invAccountCode + ' - ' + invAccountName);
                $('#preview-dr-amt').text(totalVal > 0 ? '+' + formatted : '₦0.00');
                var crLabel = '2100 - Accounts Payable' + (supText ? ' (' + supText + ')' : ' (Select Supplier)');
                $('#preview-cr-acc').text(crLabel);
                $('#preview-cr-amt').text(totalVal > 0 ? '+' + formatted : '₦0.00');
                if (rawQty <= 0 && unitCost <= 0) {
                    $('#preview-explanation').text('Enter quantity and cost price to calculate the Accounts Payable liability owed to ' + (supText || 'the selected supplier') + '.');
                } else if (rawQty <= 0) {
                    $('#preview-explanation').text('Enter batch quantity to calculate the Accounts Payable liability owed to ' + (supText || 'the selected supplier') + '.');
                } else if (unitCost <= 0) {
                    $('#preview-explanation').text('Enter unit cost price to compute the Accounts Payable liability owed to ' + (supText || 'the selected supplier') + '.');
                } else {
                    $('#preview-explanation').text('Increases inventory asset and creates an accounts payable liability owed to ' + (supText || 'the selected supplier') + '.');
                }
            } else if (acqType === 'cash') {
                $('#preview-dr-acc').text(invAccountCode + ' - ' + invAccountName);
                $('#preview-dr-amt').text(totalVal > 0 ? '+' + formatted : '₦0.00');
                $('#preview-cr-acc').text('1030 - Petty Cash / Store Till');
                $('#preview-cr-amt').text(totalVal > 0 ? '+' + formatted : '₦0.00');
                if (rawQty <= 0 || unitCost <= 0) {
                    $('#preview-explanation').text('Enter quantity and cost price to calculate the immediate cash / till disbursement.');
                } else {
                    $('#preview-explanation').text('Increases inventory asset and records an immediate cash/till disbursement.');
                }
            } else if (acqType === 'opening_stock') {
                $('#preview-dr-acc').text(invAccountCode + ' - ' + invAccountName);
                $('#preview-dr-amt').text(totalVal > 0 ? '+' + formatted : '₦0.00');
                $('#preview-cr-acc').text('3100 - Retained Earnings (Opening Equity)');
                $('#preview-cr-amt').text(totalVal > 0 ? '+' + formatted : '₦0.00');
                if (rawQty <= 0 || unitCost <= 0) {
                    $('#preview-explanation').text('Enter quantity and cost price to calculate the opening equity valuation.');
                } else {
                    $('#preview-explanation').text('Recognizes initial inventory valuation against retained earnings equity without debt.');
                }
            }
        };

        window.updateAdjGLPreview = function() {
            var qty = parseFloat($('#adj-base-qty-hidden').val()) || 0;
            var cost = (adjSelectedBatch && adjSelectedBatch.cost_price) ? parseFloat(adjSelectedBatch.cost_price) : 0;
            var total = qty * cost;
            var formatted = '₦' + total.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});

            if (adjSelectedType === 'add') {
                $('#adj-preview-dr').text('1310 - Inventory - Medical Supplies');
                $('#adj-preview-dr-amt').text(qty > 0 ? '+' + formatted : '₦0.00');
                $('#adj-preview-cr').text('4230 - Stock Variance Gain');
                $('#adj-preview-cr-amt').text(qty > 0 ? '+' + formatted : '₦0.00');
            } else {
                $('#adj-preview-dr').text('5050 - Inventory Shrinkage Loss');
                $('#adj-preview-dr-amt').text(qty > 0 ? '+' + formatted : '₦0.00');
                $('#adj-preview-cr').text('1310 - Inventory - Medical Supplies');
                $('#adj-preview-cr-amt').text(qty > 0 ? '-' + formatted : '₦0.00');
            }
        };

        window.updateDamageGLPreview = function() {
            var baseQty = parseFloat($('#dmg-base-qty-hidden').val()) || 0;
            var unitCost = parseFloat($('#damage-unit-cost').val()) || 0;
            var total = baseQty * unitCost;
            var formatted = '₦' + total.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
            var dmgType = $('#damage-type').val();
            var drLabel = (dmgType === 'expired') ? '5040 - Expired Stock Write-off' : '5030 - Damaged Goods Write-off';

            $('#dmg-preview-dr').text(drLabel);
            $('#dmg-preview-dr-amt').text(baseQty > 0 ? '+' + formatted : '₦0.00');
            $('#dmg-preview-cr-amt').text(baseQty > 0 ? '-' + formatted : '₦0.00');
        };

        window.updateReturnGLPreview = function() {
            var qty = parseFloat($('#return-qty').val()) || 0;
            var cost = parseFloat($('#modal-return-batch').data('cost-price')) || 0;
            var total = qty * cost;
            var formatted = '₦' + total.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
            var settlement = $('#return-settlement-type').val();

            var drLabel = '2100 - Accounts Payable (Supplier Credit Note)';
            if (settlement === 'cash_refund') {
                drLabel = '1010 - Cash in Hand (Cash Refund Received)';
            } else if (settlement === 'receivable') {
                drLabel = '1200 - Accounts Receivable (Supplier Refund Due)';
            } else if (settlement === 'no_financial_impact') {
                drLabel = 'No Financial Impact (Donation Stock)';
            }

            $('#return-preview-dr').text(drLabel);
            $('#return-preview-dr-amt').text(qty > 0 ? '+' + formatted : '₦0.00');
            $('#return-preview-cr').text('1310 - Inventory - Medical Supplies');
            $('#return-preview-cr-amt').text(qty > 0 ? '-' + formatted : '₦0.00');
        };

        // Wire inputs to live GL previews
        $(document).on('input change select2:select select2:clear', '#batch-qty, #batch-cost-price, #tally-batch-supplier, #batch-store, #batch-product, #batch-packaging, input[name="acquisition_type"], #tally_is_donation', function() {
            window.updateTallyBatchGLPreview();
        });

        $(document).on('input change select2:select select2:clear', '#return-qty, #return-settlement-type', function() {
            window.updateReturnGLPreview();
        });

        $(document).on('input change select2:select select2:clear', '#damage-qty, #dmg-packaging, #damage-type, #damage-unit-cost', function() {
            if (typeof window.calculateDmgBaseQty === 'function') window.calculateDmgBaseQty();
            window.updateDamageGLPreview();
        });

        $(document).on('input change select2:select select2:clear', '#adj-qty, #adj-packaging, input[name="adjustment_type"], #adj-reason', function() {
            if (typeof window.calculateAdjBaseQty === 'function') window.calculateAdjBaseQty();
            window.updateAdjGLPreview();
        });

        // ─── Modal Form Handlers: Edit, Void Batch, Return, Void Adjustment ────────
        // Modal 10: Edit Batch
        $('#form-edit-batch').on('submit', function(e) {
            e.preventDefault();
            var batchId = $('#edit-batch-id').val();
            var $btn = $('#btn-submit-edit-batch').prop('disabled', true).html('<span class="spinner-border spinner-border-sm"></span> Saving…');
            var postUrl = wbRoute('inventory.store-workbench.batch.update', '/inventory/store-workbench/batch/' + batchId + '/update').replace(':id', batchId);

            $.ajax({
                url: postUrl,
                method: 'POST',
                data: $(this).serialize(),
                dataType: 'json'
            })
            .done(function(res) {
                if (res.success) {
                    toast(res.message || 'Batch updated successfully');
                    $('#modal-edit-batch').modal('hide');
                    loadTally();
                } else {
                    toast(res.message || 'Error updating batch', 'error');
                }
            })
            .fail(function(xhr) {
                var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Failed to update batch';
                toast(msg, 'error');
            })
            .always(function() {
                $btn.prop('disabled', false).html('<i class="mdi mdi-check mr-1"></i>Save Changes');
            });
        });

        // Modal 11: Void Batch (Recorded in Error)
        $('#form-void-batch').on('submit', function(e) {
            e.preventDefault();
            var batchId = $('#void-batch-id').val();
            var $btn = $('#btn-submit-void-batch').prop('disabled', true).html('<span class="spinner-border spinner-border-sm"></span> Voiding…');
            var postUrl = wbRoute('inventory.store-workbench.batch.void', '/inventory/store-workbench/batch/' + batchId + '/void').replace(':id', batchId);

            $.ajax({
                url: postUrl,
                method: 'POST',
                data: $(this).serialize(),
                dataType: 'json'
            })
            .done(function(res) {
                if (res.success) {
                    toast(res.message || 'Batch voided successfully');
                    $('#modal-void-batch').modal('hide');
                    loadTally();
                } else {
                    toast(res.message || 'Error voiding batch', 'error');
                }
            })
            .fail(function(xhr) {
                var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Failed to void batch';
                toast(msg, 'error');
            })
            .always(function() {
                $btn.prop('disabled', false).html('<i class="mdi mdi-close-octagon mr-1"></i>Confirm Void Batch');
            });
        });

        // Modal 12: Return Batch to Supplier
        $('#form-return-batch').on('submit', function(e) {
            e.preventDefault();
            var batchId = $('#return-batch-id').val();
            var $btn = $('#btn-submit-return-batch').prop('disabled', true).html('<span class="spinner-border spinner-border-sm"></span> Processing…');
            var postUrl = wbRoute('inventory.store-workbench.batch.return', '/inventory/store-workbench/batch/' + batchId + '/return').replace(':id', batchId);

            $.ajax({
                url: postUrl,
                method: 'POST',
                data: $(this).serialize(),
                dataType: 'json'
            })
            .done(function(res) {
                if (res.success) {
                    toast(res.message || 'Return processed successfully');
                    $('#modal-return-batch').modal('hide');
                    loadTally();
                } else {
                    toast(res.message || 'Error processing return', 'error');
                }
            })
            .fail(function(xhr) {
                var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Failed to process return';
                toast(msg, 'error');
            })
            .always(function() {
                $btn.prop('disabled', false).html('<i class="mdi mdi-check mr-1"></i>Process Return');
            });
        });

        // Modal 13: Void Adjustment (Recorded in Error)
        $(document).on('click', '.btn-row-void-adj', function(e) {
            e.preventDefault();
            var txId = $(this).data('txid');
            var pName = $(this).data('pname');
            var bNum = $(this).data('bnum');
            var qty = $(this).data('qty');
            var type = $(this).data('type');
            var notes = $(this).data('notes');

            $('#void-adj-tx-id').val(txId);
            $('#void-adj-tx-id-display').text('#' + txId);
            $('#void-adj-type-display').text(type + ' (' + (pName ? pName + ' - ' : '') + 'Batch #' + bNum + ')');
            $('#void-adj-qty-display').text(qty + ' units');
            $('#void-adj-notes-display').text(notes || 'None recorded');
            $('#void-adj-reason').val('');

            $('#modal-void-adjustment').modal('show');
        });

        $('#form-void-adjustment').on('submit', function(e) {
            e.preventDefault();
            var txId = $('#void-adj-tx-id').val();
            var $btn = $('#btn-submit-void-adj').prop('disabled', true).html('<span class="spinner-border spinner-border-sm"></span> Voiding…');
            var postUrl = wbRoute('inventory.store-workbench.adjustment.void', '/inventory/store-workbench/adjustment/' + txId + '/void').replace(':id', txId);

            $.ajax({
                url: postUrl,
                method: 'POST',
                data: $(this).serialize(),
                dataType: 'json'
            })
            .done(function(res) {
                if (res.success) {
                    toast(res.message || 'Adjustment voided and reversed successfully');
                    $('#modal-void-adjustment').modal('hide');
                    loadTally();
                } else {
                    toast(res.message || 'Error voiding adjustment', 'error');
                }
            })
            .fail(function(xhr) {
                var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Failed to void adjustment';
                toast(msg, 'error');
            })
            .always(function() {
                $btn.prop('disabled', false).html('<i class="mdi mdi-undo mr-1"></i>Confirm Void Adjustment');
            });
        });

        // ─── Modal 10: Edit Batch Details from row ───────────────────────
        $(document).on('click', '.btn-row-edit-batch', function(e) {
            e.preventDefault();
            $('#edit-batch-picker-group').hide();
            var bid = $(this).data('bid');
            var bnum = $(this).data('bnum');
            var bname = $(this).data('bname');
            var supid = $(this).data('supid');
            var cost = parseFloat($(this).data('cost')) || 0;
            var exp = $(this).data('exp');
            var qty = $(this).data('qty');
            var notes = $(this).data('notes');

            $('#edit-batch-id').val(bid);
            $('#edit-batch-number').val(bnum);
            $('#edit-batch-name').val(bname);
            $('#edit-batch-supplier').val(supid).trigger('change');
            $('#edit-batch-cost-price').val(cost.toFixed(2));
            $('#edit-batch-expiry-date').val(exp);
            $('#edit-batch-qty-display').val(qty + ' units (Locked)');
            $('#edit-batch-notes').val(notes);

            $('#modal-edit-batch').modal('show');
        });

        // ─── Modal 11: Void Batch (Recorded in Error) from row ────────────
        $(document).on('click', '.btn-row-void-batch', function(e) {
            e.preventDefault();
            var bid = $(this).data('bid');
            var bnum = $(this).data('bnum');
            var qty = parseFloat($(this).data('qty')) || 0;
            var cost = parseFloat($(this).data('cost')) || 0;
            var totalVal = qty * cost;

            $('#void-batch-id').val(bid);
            $('#void-batch-number-display').text(bnum);
            $('#void-batch-qty-display').text(qty + ' units');
            var formatted = '₦' + totalVal.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
            $('#void-batch-value-display').text(formatted);
            $('#void-preview-dr-amt').text('+' + formatted);
            $('#void-preview-cr-amt').text('-' + formatted);
            $('#void-batch-reason').val('');

            $('#modal-void-batch').modal('show');
        });

        // ─── Modal 12: Return Batch to Supplier from row ─────────────────
        $(document).on('click', '.btn-row-return-batch', function(e) {
            e.preventDefault();
            var bid = $(this).data('bid');
            var bnum = $(this).data('bnum');
            var pname = $(this).data('pname');
            var qty = parseFloat($(this).data('qty')) || 1;
            var cost = parseFloat($(this).data('cost')) || 0;
            var supid = $(this).data('supid');
            var supname = $(this).data('supname') || 'Supplier';

            $('#return-batch-picker-group').hide();
            $('#return-batch-id').val(bid);
            $('#return-batch-supplier-id').val(supid);
            $('#return-product-name').text(pname);
            $('#return-batch-supplier-info').text(bnum + ' (' + supname + ')');
            $('#return-available-qty').text(qty);
            $('#return-qty').val(Math.min(1, qty)).attr('max', qty);
            $('#return-max-hint').text('Max ' + qty + ' units');
            $('#modal-return-batch').data('cost-price', cost);
            $('#return-notes').val('');

            if (typeof window.updateReturnGLPreview === 'function') {
                window.updateReturnGLPreview();
            }

            $('#modal-return-batch').modal('show');
        });

        // ─── Floating Toolbar: Return Batch to Supplier ───────────────────
        $('#tb-return-batch').on('click', function(e) {
            e.preventDefault();
            var storeId = $('#filter-store').val() || currentStoreId;
            var productId = $('#filter-product').val() || '';

            if (!storeId) {
                toast('Please select a store to view returnable batches', 'error');
                return;
            }

            $('#return-batch-picker').empty().append('<option value="">— Loading store batches… —</option>');
            $('#return-batch-picker-group').show();
            $('#return-product-name').text('—');
            $('#return-batch-supplier-info').text('—');
            $('#return-available-qty').text('0');
            $('#return-qty').val(1).removeAttr('max');
            $('#return-max-hint').text('');
            $('#modal-return-batch').data('cost-price', 0);
            $('#return-batch-id').val('');
            $('#return-batch-supplier-id').val('');
            if (typeof window.updateReturnGLPreview === 'function') {
                window.updateReturnGLPreview();
            }

            $('#modal-return-batch').modal('show');

            $.get(wbRoute('inventory.store-workbench.store-batches', '/inventory/store-workbench/ajax/store-batches'), {
                store_id: storeId,
                product_id: productId
            }).done(function(res) {
                var $picker = $('#return-batch-picker').empty();
                $picker.append('<option value="">— Select a Batch to Return (' + (res.batches ? res.batches.length : 0) + ' active) —</option>');
                if (res.batches && res.batches.length > 0) {
                    $.each(res.batches, function(_, b) {
                        var optText = b.product_name + ' | Batch: ' + b.batch_number + ' (' + b.current_qty + ' ' + (b.base_unit_name || 'units') + ' avail) - ' + (b.supplier_name || 'Supplier');
                        var $opt = $('<option>', {
                            value: b.id,
                            text: optText
                        }).data('batch', b);
                        $picker.append($opt);
                    });
                } else {
                    $picker.append('<option value="" disabled>No active batches with stock found in this store</option>');
                }
            }).fail(function() {
                $('#return-batch-picker').empty().append('<option value="">Failed to load batches</option>');
            });
        });

        // Batch Picker Change Handler
        $('#return-batch-picker').on('change', function() {
            var selectedOpt = $(this).find('option:selected');
            var b = selectedOpt.data('batch');
            if (b) {
                $('#return-batch-id').val(b.id);
                $('#return-batch-supplier-id').val(b.supplier_id || '');
                $('#return-product-name').text(b.product_name);
                $('#return-batch-supplier-info').text(b.batch_number + ' (' + (b.supplier_name || 'Supplier') + ')');
                $('#return-available-qty').text(b.current_qty);
                $('#return-qty').val(Math.min(1, b.current_qty)).attr('max', b.current_qty);
                $('#return-max-hint').text('Max ' + b.current_qty + ' units');
                $('#modal-return-batch').data('cost-price', b.cost_price || 0);
            } else {
                $('#return-batch-id').val('');
                $('#return-product-name').text('—');
                $('#return-batch-supplier-info').text('—');
                $('#return-available-qty').text('0');
                $('#modal-return-batch').data('cost-price', 0);
            }
            if (typeof window.updateReturnGLPreview === 'function') {
                window.updateReturnGLPreview();
            }
        });

        // ─── Floating Toolbar: Edit Batch Details ─────────────────────────
        $('#tb-edit-batch').on('click', function(e) {
            e.preventDefault();
            var storeId = $('#filter-store').val() || currentStoreId;
            var productId = $('#filter-product').val() || '';

            if (!storeId) {
                toast('Please select a store to view batches', 'error');
                return;
            }

            $('#edit-batch-picker').empty().append('<option value="">— Loading store batches… —</option>');
            $('#edit-batch-picker-group').show();
            $('#edit-batch-id').val('');
            $('#edit-batch-number').val('');
            $('#edit-batch-name').val('');
            $('#edit-batch-supplier').val('').trigger('change');
            $('#edit-batch-cost-price').val('');
            $('#edit-batch-expiry-date').val('');
            $('#edit-batch-qty-display').val('—');
            $('#edit-batch-notes').val('');

            $('#modal-edit-batch').modal('show');

            $.get(wbRoute('inventory.store-workbench.store-batches', '/inventory/store-workbench/ajax/store-batches'), {
                store_id: storeId,
                product_id: productId
            }).done(function(res) {
                var $picker = $('#edit-batch-picker').empty();
                $picker.append('<option value="">— Select a Batch to Edit (' + (res.batches ? res.batches.length : 0) + ' active) —</option>');
                if (res.batches && res.batches.length > 0) {
                    $.each(res.batches, function(_, b) {
                        var optText = b.product_name + ' | Batch: ' + b.batch_number + ' (' + b.current_qty + ' ' + (b.base_unit_name || 'units') + ' avail) - ' + (b.supplier_name || 'Supplier');
                        var $opt = $('<option>', {
                            value: b.id,
                            text: optText
                        }).data('batch', b);
                        $picker.append($opt);
                    });
                } else {
                    $picker.append('<option value="" disabled>No active batches found in this store</option>');
                }
            }).fail(function() {
                $('#edit-batch-picker').empty().append('<option value="">Failed to load batches</option>');
            });
        });

        // Edit Batch Picker Change Handler
        $('#edit-batch-picker').on('change', function() {
            var selectedOpt = $(this).find('option:selected');
            var b = selectedOpt.data('batch');
            if (b) {
                $('#edit-batch-id').val(b.id);
                $('#edit-batch-number').val(b.batch_number || '');
                $('#edit-batch-name').val(b.batch_name || '');
                $('#edit-batch-supplier').val(b.supplier_id || '').trigger('change');
                $('#edit-batch-cost-price').val(parseFloat(b.cost_price || 0).toFixed(2));
                $('#edit-batch-expiry-date').val(b.expiry_date || '');
                $('#edit-batch-qty-display').val(b.current_qty + ' units (Locked)');
                $('#edit-batch-notes').val(b.notes || '');
            } else {
                $('#edit-batch-id').val('');
                $('#edit-batch-number').val('');
                $('#edit-batch-name').val('');
                $('#edit-batch-supplier').val('').trigger('change');
                $('#edit-batch-cost-price').val('');
                $('#edit-batch-expiry-date').val('');
                $('#edit-batch-qty-display').val('—');
                $('#edit-batch-notes').val('');
            }
        });

    })();

/* ── Line details panel ────────────────────────────────────────────────────── */
(function () {
    function esc(v) {
        return String(v === null || v === undefined ? '' : v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }
    function money(n) {
        return '₦' + Number(n || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }
    function rows(obj) {
        var out = '';
        Object.keys(obj || {}).forEach(function (k) {
            var v = obj[k];
            if (v === null || v === undefined || v === '') return;
            out += '<tr><th class="text-muted font-weight-normal" style="width:38%;">' + esc(k) + '</th><td>' + esc(v) + '</td></tr>';
        });
        return out ? '<table class="table table-sm mb-0">' + out + '</table>' : '<p class="text-muted small mb-0">Nothing more recorded.</p>';
    }
    function section(icon, title, body, extra) {
        return '<div class="mb-3"><h6 class="text-uppercase small font-weight-bold mb-2" style="letter-spacing:.04em;"><i class="mdi ' + icon + ' mr-1"></i>' + esc(title) + (extra || '') + '</h6>' + body + '</div>';
    }

    function render(d) {
        var m = d.movement, b = d.batch, ref = d.reference, a = d.audit;
        var sign = m.direction === 'in' ? '+' : (m.direction === 'out' ? '−' : '±');
        var colour = m.direction === 'in' ? '#15803d' : (m.direction === 'out' ? '#b91c1c' : '#b45309');
        var html = '<div class="d-flex flex-wrap align-items-center justify-content-between mb-3 p-3 rounded" style="background:#f8fafc;">' +
            '<div><div class="small text-muted">' + esc(m.date) + ' · ' + esc(m.type) + (m.voided ? ' · <span class="badge badge-secondary">Voided</span>' : '') + '</div>' +
            '<div style="font-size:1.4rem; font-weight:700; color:' + colour + ';">' + sign + esc(m.qty) + ' ' + esc(m.unit) + '</div></div>' +
            '<div class="text-right"><div class="small text-muted">Value at batch cost</div><div style="font-weight:700;">' + esc(m.qty) + ' × ' + money(m.unit_cost) + ' = ' + money(m.value) + '</div></div></div>';

        html += section('mdi-swap-horizontal', 'Movement', rows({
            'Recorded by': m.performed_by, 'Batch balance after': m.batch_balance_after, 'Notes': m.notes, 'Void reason': m.void_reason,
        }));

        if (ref) {
            var link = ref.url ? ' <a href="' + esc(ref.url) + '" target="_blank" class="ml-1 text-lowercase font-weight-normal">open <i class="mdi mdi-open-in-new"></i></a>' : '';
            var who = ref.patient ? '<div class="alert alert-light border py-2 mb-2"><i class="mdi mdi-account mr-1"></i><strong>' + esc(ref.patient.name) + '</strong></div>' : '';
            html += section('mdi-file-document-outline', ref.kind + ' · ' + ref.title, who + rows(ref.fields), link);
        }

        if (b) {
            html += section('mdi-package-variant', 'Batch ' + (b.number || ''), rows({
                'Product': b.product + (b.product_code ? ' (' + b.product_code + ')' : ''), 'Store': b.store, 'Supplier / donor': b.supplier,
                'How it came in': b.acquisition || b.source, 'Received': b.received, 'Expiry': b.expiry,
                'Unit cost': b.donation ? 'Donation (₦0.00)' : money(b.unit_cost), 'Received qty': b.initial_qty, 'Left in batch now': b.current_qty,
            }));
        }

        var j = (d.journals || []).map(function (e) {
            var lines = e.lines.map(function (l) {
                return '<tr><td>' + esc(l.account) + '</td><td class="text-right">' + (l.debit ? money(l.debit) : '') + '</td><td class="text-right">' + (l.credit ? money(l.credit) : '') + '</td></tr>';
            }).join('');
            return '<div class="border rounded p-2 mb-2"><div class="d-flex justify-content-between small mb-1"><a href="' + esc(e.url) + '" target="_blank"><strong>' + esc(e.number) + '</strong></a><span class="text-muted">' + esc(e.date) + ' · ' + esc(e.status) + '</span></div>' +
                '<div class="small text-muted mb-1">' + esc(e.description) + '</div>' +
                '<table class="table table-sm mb-0"><thead><tr><th>Account</th><th class="text-right">Debit</th><th class="text-right">Credit</th></tr></thead><tbody>' + lines + '</tbody></table></div>';
        }).join('');
        html += section('mdi-book-open-variant', 'Ledger', j || '<p class="text-muted small mb-0">No journal for this line (a transfer within the same inventory account, a donation, or a zero-cost batch).</p>');

        var auditText = a.audited ? 'Audited by ' + (a.audited_by || '—') + ' · ' + (a.audited_at || '') : 'Not yet audited';
        html += section('mdi-shield-check-outline', 'Ops Audit', rows({
            'Status': auditText, 'Queried': a.queried ? 'Yes' : null, 'Query': a.query_notes, 'Resolved': a.queried ? (a.resolved ? 'Yes' : 'Open') : null, 'Resolution': a.resolution,
        }));
        return html;
    }

    $(document).on('click', '.btn-row-details', function () {
        var $body = $('#tally-line-body');
        var url = String($body.data('url')).replace('__ID__', $(this).data('txid'));
        $body.html('<div class="text-center text-muted py-4"><span class="spinner-border spinner-border-sm mr-2"></span>Loading…</div>');
        $('#modal-tally-line').modal('show');
        $.get(url).done(function (res) {
            $body.html(render(res.details));
        }).fail(function () {
            $body.html('<div class="alert alert-danger mb-0">Could not load this line. Try again.</div>');
        });
    });

    $(document).on('click', '#btn-tally-edit-price', function () {
        var sp = $('#sum-sale-price-chip').data('store-price') || {};
        var storeId = $('#filter-store').val();
        var productId = $('#filter-product').val();
        if (!storeId || !productId) return;
        var upsertUrl = (window.WORKBENCH_CONFIG && window.WORKBENCH_CONFIG.routes && window.WORKBENCH_CONFIG.routes['inventory.store-prices.upsert'])
            ? window.WORKBENCH_CONFIG.routes['inventory.store-prices.upsert']
            : '/inventory/store-product-prices/upsert';
        var csrf = (window.WORKBENCH_CONFIG && window.WORKBENCH_CONFIG.csrf) ? window.WORKBENCH_CONFIG.csrf : $('meta[name="csrf-token"]').attr('content');

        function submitStorePrice(val, reset) {
            $.ajax({
                url: upsertUrl,
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf },
                data: {
                    store_id: storeId,
                    product_id: productId,
                    sale_price: reset ? '' : val,
                    reset_to_global: reset ? 1 : 0
                },
                success: function (res) {
                    if (res && res.success) {
                        if (typeof toastr !== 'undefined') toastr.success(res.message || 'Store selling price updated');
                        $('#btn-apply-filter').trigger('click');
                    }
                },
                error: function (xhr) {
                    var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Could not update store price';
                    if (typeof toastr !== 'undefined') toastr.error(msg);
                    else alert(msg);
                }
            });
        }

        if (typeof Swal !== 'undefined') {
            var baseUnit = sp.base_unit_name || 'Piece';
            var pkgs = Array.isArray(sp.packagings) ? sp.packagings : [];
            var helper = window.PackagingPriceHelper;
            var unitOptionsHtml = '<option value="1" data-factor="1" data-pkg-name="' + esc(baseUnit) + '">' + esc(baseUnit) + ' (Base Unit, 1)</option>';
            pkgs.forEach(function (p) {
                var f = parseFloat(p.base_unit_qty || 1) || 1;
                if (f > 1) {
                    unitOptionsHtml += '<option value="' + f + '" data-factor="' + f + '" data-pkg-name="' + esc(p.name) + '">' + esc(p.name) + ' (' + f + ' ' + esc(baseUnit) + ')</option>';
                }
            });
            var levelsHtml = helper ? helper.buildLevelsSummaryHtml(baseUnit, pkgs) : ('<span class="badge badge-primary">Base: ' + esc(baseUnit) + '</span>');

            Swal.fire({
                title: 'Store Selling Price',
                html: '<div class="text-left small text-muted mb-2">Global default: <strong>₦' + Number(sp.global_price || 0).toLocaleString('en-US', { minimumFractionDigits: 2 }) + '</strong> / ' + esc(baseUnit) + '</div>' +
                      '<div class="text-left mb-2">' + levelsHtml + '</div>' +
                      '<div class="text-left mb-2"><label class="small font-weight-bold mb-1">Pricing Unit</label><select id="swal-store-price-unit" class="form-control form-control-sm">' + unitOptionsHtml + '</select></div>' +
                      '<div class="text-left mb-1"><label class="small font-weight-bold mb-1" id="swal-store-price-label">Selling Price (per ' + esc(baseUnit) + ')</label><input id="swal-store-sale-price" type="number" step="0.01" min="0" class="form-control" value="' + Number(sp.sale_price || 0).toFixed(2) + '"></div>' +
                      '<div id="swal-store-price-preview" class="text-left small mt-2 p-2 rounded border bg-light"></div>',
                showCancelButton: true,
                showDenyButton: !!sp.has_store_price,
                confirmButtonText: 'Save Store Price',
                denyButtonText: 'Reset to Global',
                didOpen: function () {
                    var unitSel = document.getElementById('swal-store-price-unit');
                    var inp = document.getElementById('swal-store-sale-price');
                    var lbl = document.getElementById('swal-store-price-label');
                    var prev = document.getElementById('swal-store-price-preview');
                    var levels = helper ? helper.normalize(baseUnit, pkgs) : [];
                    var prevFactor = 1;
                    function refreshSwalPreview() {
                        var meta = helper ? helper.selectedUnitMeta(unitSel) : { factor: parseFloat(unitSel.value) || 1, pkgName: baseUnit };
                        lbl.textContent = 'Selling Price (per ' + meta.pkgName + ')';
                        prev.innerHTML = helper ? helper.buildConversionHtml(inp.value, meta.factor, meta.pkgName, baseUnit, levels) : '';
                    }
                    unitSel.addEventListener('change', function () {
                        var meta = helper ? helper.selectedUnitMeta(unitSel) : { factor: parseFloat(unitSel.value) || 1, pkgName: baseUnit };
                        var cur = parseFloat(inp.value);
                        if (Number.isFinite(cur) && prevFactor > 0) {
                            inp.value = ((cur / prevFactor) * meta.factor).toFixed(2);
                        }
                        prevFactor = meta.factor;
                        refreshSwalPreview();
                    });
                    inp.addEventListener('input', refreshSwalPreview);
                    refreshSwalPreview();
                },
                preConfirm: function () {
                    var unitSel = document.getElementById('swal-store-price-unit');
                    var meta = helper ? helper.selectedUnitMeta(unitSel) : { factor: parseFloat(unitSel.value) || 1 };
                    var raw = parseFloat(document.getElementById('swal-store-sale-price').value);
                    if (!Number.isFinite(raw) || raw < 0) return '';
                    return (raw / (meta.factor || 1)).toFixed(2);
                }
            }).then(function (r) {
                if (r.isConfirmed) submitStorePrice(r.value, false);
                else if (r.isDenied) submitStorePrice('', true);
            });
        } else {
            var next = prompt('Enter selling price for this store (leave empty to reset to global ₦' + Number(sp.global_price || 0).toFixed(2) + '):', Number(sp.sale_price || 0).toFixed(2));
            if (next !== null) submitStorePrice(next, next.trim() === '');
        }
    });
})();


/**
 * Shared Packaging-Level Pricing & Tariff Helper (Web)
 *
 * Ensures every product price, store override, and HMO tariff entry indicates
 * the item's canonical base unit and packaging hierarchy, lets staff enter prices
 * per packaging level (e.g. 1,000 NGN per Pack of 10 -> 100 NGN per Tablet),
 * and converts back to canonical base-unit amounts for database storage.
 */
(function (window) {
    'use strict';

    var _pkgCache = {};

    function esc(v) {
        return String(v === null || v === undefined ? '' : v)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function toNum(v) {
        var n = parseFloat(v);
        return Number.isFinite(n) ? n : NaN;
    }

    function fmtMoney(val, maxDec) {
        var n = toNum(val);
        if (!Number.isFinite(n)) n = 0;
        var dec = maxDec !== undefined ? maxDec : 4;
        return '₦' + n.toLocaleString('en-US', {
            minimumFractionDigits: 2,
            maximumFractionDigits: Math.max(2, dec),
        });
    }

    function normalize(baseUnit, packagings) {
        var unit = (baseUnit && String(baseUnit).trim()) ? String(baseUnit).trim() : 'Unit';
        var list = [{
            id: '',
            name: unit,
            label: unit + ' (Base Unit, 1)',
            factor: 1,
            is_base: true,
        }];

        var pkgs = Array.isArray(packagings) ? packagings.slice() : [];
        pkgs.sort(function (a, b) {
            return (parseInt(a.level || 0, 10) - parseInt(b.level || 0, 10))
                || ((parseFloat(a.base_unit_qty) || 1) - (parseFloat(b.base_unit_qty) || 1));
        });

        pkgs.forEach(function (p) {
            var factor = parseFloat(p.base_unit_qty || p.factor || 0);
            if (!(factor > 0) || Math.abs(factor - 1) < 0.0001) return;
            var pName = (p.name || 'Pack').trim();
            list.push({
                id: p.id !== undefined && p.id !== null ? String(p.id) : '',
                name: pName,
                label: pName + ' (' + factor + ' ' + unit + ')',
                factor: factor,
                is_base: false,
                is_default_purchase: !!p.is_default_purchase,
                is_default_dispense: !!p.is_default_dispense,
            });
        });

        return list;
    }

    function populateSelect($select, baseUnit, packagings, opts) {
        opts = opts || {};
        var levels = normalize(baseUnit, packagings);
        var el = $select && $select.jquery ? $select[0] : $select;
        if (!el) return levels;

        el.innerHTML = '';
        levels.forEach(function (lvl) {
            var opt = document.createElement('option');
            opt.value = lvl.factor;
            opt.textContent = lvl.label;
            opt.dataset.factor = String(lvl.factor);
            opt.dataset.pkgId = lvl.id;
            opt.dataset.pkgName = lvl.name;
            opt.dataset.isBase = lvl.is_base ? '1' : '0';
            if (opts.selectDefaultPurchase && lvl.is_default_purchase) {
                opt.selected = true;
            } else if (opts.selectDefaultDispense && lvl.is_default_dispense) {
                opt.selected = true;
            } else if (opts.selectedFactor && Math.abs(lvl.factor - parseFloat(opts.selectedFactor)) < 0.0001) {
                opt.selected = true;
            }
            el.appendChild(opt);
        });

        return levels;
    }

    function toBaseUnit(enteredVal, factor) {
        var val = toNum(enteredVal);
        var f = toNum(factor);
        if (!Number.isFinite(val)) return NaN;
        if (!Number.isFinite(f) || f <= 0) f = 1;
        return val / f;
    }

    function fromBaseUnit(baseVal, factor) {
        var val = toNum(baseVal);
        var f = toNum(factor);
        if (!Number.isFinite(val)) return NaN;
        if (!Number.isFinite(f) || f <= 0) f = 1;
        return val * f;
    }

    function selectedUnitMeta($select) {
        var el = $select && $select.jquery ? $select[0] : $select;
        if (!el || el.selectedIndex < 0) {
            return { factor: 1, pkgName: 'Unit', isBase: true };
        }
        var opt = el.options[el.selectedIndex];
        var f = parseFloat(opt.dataset.factor || opt.value || '1');
        if (!Number.isFinite(f) || f <= 0) f = 1;
        return {
            factor: f,
            pkgId: opt.dataset.pkgId || '',
            pkgName: opt.dataset.pkgName || opt.textContent || 'Unit',
            isBase: f === 1,
        };
    }

    function buildConversionHtml(enteredVal, factor, pkgName, baseUnit, levels, verb) {
        var val = toNum(enteredVal);
        var unit = (baseUnit && String(baseUnit).trim()) ? String(baseUnit).trim() : 'Unit';
        var suffix = verb || 'saved per base unit';
        if (!Number.isFinite(val) || enteredVal === '' || enteredVal === null) {
            return '<span class="text-muted">Stored per <strong>' + esc(unit) + '</strong></span>';
        }
        var f = (Number.isFinite(factor) && factor > 0) ? factor : 1;
        if (f > 1) {
            var basePrice = val / f;
            return '<span class="text-success font-weight-bold">' +
                fmtMoney(val, 2) + ' / ' + esc(pkgName) + ' ÷ ' + f +
                ' = ' + fmtMoney(basePrice, 4) + ' / ' + esc(unit) +
                '</span> <span class="text-muted">(' + esc(suffix) + ')</span>';
        }
        var packNotes = [];
        (levels || []).forEach(function (l) {
            if (!l.is_base && packNotes.length < 3) {
                packNotes.push(esc(l.name) + ' (' + l.factor + ') = ' + fmtMoney(val * l.factor, 2));
            }
        });
        if (packNotes.length > 0) {
            return '<span class="text-dark font-weight-semibold">' + fmtMoney(val, 2) + ' / ' + esc(unit) + '</span>' +
                ' <span class="text-muted">· ' + packNotes.join(' · ') + '</span>';
        }
        return '<span class="text-muted">' + fmtMoney(val, 2) + ' per ' + esc(unit) + ' (base unit)</span>';
    }

    function buildLevelsSummaryHtml(baseUnit, packagings) {
        var levels = normalize(baseUnit, packagings);
        var parts = ['<span class="badge badge-primary mr-1">Base Unit: ' + esc(levels[0].name) + '</span>'];
        levels.slice(1).forEach(function (l) {
            parts.push('<span class="badge badge-light border text-dark mr-1">1 ' + esc(l.name) + ' = ' + l.factor + ' ' + esc(levels[0].name) + '</span>');
        });
        return parts.join('');
    }

    /**
     * Wraps a canonical base-unit <input> with a synchronized pack-entry clone when factor > 1,
     * keeping the canonical input ALWAYS in base units so existing listeners/form submits work safely.
     */
    function attachMirrorConverter(inputEl, opts) {
        var el = inputEl && inputEl.jquery ? inputEl[0] : inputEl;
        if (!el || el.dataset.pkgBound === '1') return null;
        el.dataset.pkgBound = '1';

        opts = opts || {};
        var baseUnit = opts.baseUnit || 'Unit';
        var levels = normalize(baseUnit, opts.packagings || []);

        var $orig = window.jQuery ? window.jQuery(el) : null;
        var clone = el.cloneNode(false);
        clone.removeAttribute('id');
        clone.removeAttribute('name');
        clone.removeAttribute('required');
        clone.classList.add('pkg-pack-mirror-input');
        clone.style.display = 'none';
        el.parentNode.insertBefore(clone, el.nextSibling);

        var hint = document.createElement('small');
        hint.className = 'd-block mt-1 pkg-conversion-hint';
        hint.style.fontSize = '0.76rem';
        clone.parentNode.insertBefore(hint, clone.nextSibling);

        var state = { factor: 1, pkgName: baseUnit, levels: levels, baseUnit: baseUnit };

        function syncHint() {
            var shownVal = state.factor > 1 ? clone.value : el.value;
            hint.innerHTML = buildConversionHtml(shownVal, state.factor, state.pkgName, state.baseUnit, state.levels, opts.verb);
        }

        function setUnit(factor, pkgName) {
            var nextFactor = parseFloat(factor) || 1;
            state.factor = nextFactor > 0 ? nextFactor : 1;
            state.pkgName = pkgName || state.baseUnit;

            var baseVal = toNum(el.value);
            if (state.factor > 1) {
                clone.value = Number.isFinite(baseVal) ? (baseVal * state.factor).toFixed(2) : '';
                clone.placeholder = 'Per ' + state.pkgName;
                el.style.display = 'none';
                clone.style.display = '';
            } else {
                clone.style.display = 'none';
                el.style.display = '';
            }
            syncHint();
        }

        clone.addEventListener('input', function () {
            var v = toNum(clone.value);
            if (!Number.isFinite(v) || clone.value === '') {
                el.value = '';
            } else {
                el.value = (v / state.factor).toFixed(2);
            }
            if ($orig) {
                $orig.trigger('input');
            } else {
                el.dispatchEvent(new Event('input', { bubbles: true }));
            }
            syncHint();
        });

        el.addEventListener('input', syncHint);
        el.addEventListener('pkg:sync', function () {
            var baseVal = toNum(el.value);
            if (state.factor > 1) {
                clone.value = Number.isFinite(baseVal) ? (baseVal * state.factor).toFixed(2) : '';
            }
            syncHint();
        });
        syncHint();

        var api = {
            setUnit: setUnit,
            refresh: syncHint,
            updateLevels: function (nextBaseUnit, nextPackagings) {
                state.baseUnit = nextBaseUnit || 'Unit';
                state.levels = normalize(state.baseUnit, nextPackagings || []);
                if (state.factor === 1) state.pkgName = state.baseUnit;
                syncHint();
            },
        };
        el._pkgConverter = api;
        return api;
    }

    /**
     * Binds a `<select data-base-unit="..." data-packagings='...'>` to a list of canonical base-unit inputs.
     */
    function initForm(selectSelector, fieldSelector, opts) {
        var selectEl = typeof selectSelector === 'string' ? document.querySelector(selectSelector) : selectSelector;
        if (!selectEl) return null;
        var baseUnit = selectEl.dataset.baseUnit || 'Unit';
        var packagings = [];
        try {
            packagings = JSON.parse(selectEl.dataset.packagings || '[]');
        } catch (e) {}

        var inputs = document.querySelectorAll(fieldSelector);
        var bindings = [];
        inputs.forEach(function (inp) {
            var b = attachMirrorConverter(inp, {
                baseUnit: baseUnit,
                packagings: packagings,
                verb: opts && opts.verb,
            });
            if (b) bindings.push(b);
        });

        function applyUnit() {
            var meta = selectedUnitMeta(selectEl);
            bindings.forEach(function (b) {
                b.setUnit(meta.factor, meta.pkgName);
            });
        }

        selectEl.addEventListener('change', applyUnit);
        applyUnit();
        return { applyUnit: applyUnit, bindings: bindings };
    }

    function fetchPackagings(url) {
        if (_pkgCache[url]) {
            return Promise.resolve(_pkgCache[url]);
        }
        return fetch(url, { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                _pkgCache[url] = data;
                return data;
            });
    }

    window.PackagingPriceHelper = {
        esc: esc,
        fmtMoney: fmtMoney,
        normalize: normalize,
        populateSelect: populateSelect,
        toBaseUnit: toBaseUnit,
        fromBaseUnit: fromBaseUnit,
        selectedUnitMeta: selectedUnitMeta,
        buildConversionHtml: buildConversionHtml,
        buildLevelsSummaryHtml: buildLevelsSummaryHtml,
        attachMirrorConverter: attachMirrorConverter,
        initForm: initForm,
        fetchPackagings: fetchPackagings,
    };
})(window);

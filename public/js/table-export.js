/**
 * Export buttons of server-side tables.
 *
 * The built-in DataTables buttons only see the rows on screen: for a server-side table that is one page. Here
 * their click is taken over for such tables, and the server is asked for every row that matches the table's
 * filters, search and order (middleware ExportsDataTable). Tables filled in the browser keep the built-in
 * buttons, which already hold all their rows.
 *
 * One listener for the whole application: no page configures anything.
 */
(function () {
    'use strict';

    var KINDS = { 'buttons-excel': 'xlsx', 'buttons-csv': 'csv', 'buttons-pdf': 'pdf', 'buttons-print': 'print' };

    function kindOf(button) {
        var found = null;
        Object.keys(KINDS).forEach(function (cls) { if (button.classList.contains(cls)) found = KINDS[cls]; });
        return found;
    }

    // The table whose button set holds this button (buttons may have been moved elsewhere on the page)
    function tableOf(button) {
        var $ = window.jQuery;
        if (!$ || !$.fn || !$.fn.dataTable) return null;
        var match = null;
        $.fn.dataTable.tables().forEach(function (node) {
            var api = new $.fn.dataTable.Api(node);
            if (!match && api.buttons && $(api.buttons().containers()).has(button).length) match = api;
        });
        return match;
    }

    function columnsOf(api) {
        var $ = window.jQuery;
        var keys = [], headings = [];
        api.settings()[0].aoColumns.forEach(function (column, i) {
            var heading = $(api.column(i).header()).text().trim();
            if (!api.column(i).visible() || typeof column.mData !== 'string' || !column.mData || !heading || /^actions?$/i.test(heading)) return;
            keys.push(column.mData);
            headings.push(heading);
        });
        return { keys: keys, headings: headings };
    }

    function titleOf(api) {
        var node = api.table().node();
        var card = node.closest('.card, .card-modern, .modal-content, .tab-pane');
        var heading = card && card.querySelector('.card-title, .card-header h5, .card-header h6, .modal-title');
        // Else the page's own heading; the browser title is only the last resort
        heading = heading || document.querySelector('.content-wrapper h2, .content-wrapper h3, .ewb-page-title, main h2, main h3, h1, h2');
        var text = (heading ? heading.textContent : document.title).replace(/\s+/g, ' ').trim();
        return text || 'Export';
    }

    function say(message, bad) {
        if (window.toastr) { window.toastr[bad ? 'error' : 'info'](message); return; }
        if (bad) window.alert(message);
    }

    function run(api, kind, button) {
        var $ = window.jQuery;
        var settings = api.settings()[0];
        var ajax = settings.ajax;
        var url = api.ajax.url() || (typeof ajax === 'string' ? ajax : ajax && ajax.url);
        var method = ((ajax && (ajax.type || ajax.method)) || 'GET').toUpperCase();
        var columns = columnsOf(api);
        var params = $.extend({}, api.ajax.params(), {
            _export: kind, _columns: columns.keys, _headings: columns.headings, _title: titleOf(api)
        });
        var token = document.querySelector('meta[name="csrf-token"]');
        var options = { method: method, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } };
        if (method === 'GET') {
            url += (url.indexOf('?') === -1 ? '?' : '&') + $.param(params);
        } else {
            options.body = $.param(params);
            options.headers['Content-Type'] = 'application/x-www-form-urlencoded';
            if (token) options.headers['X-CSRF-TOKEN'] = token.getAttribute('content');
        }

        // Opened on the click itself, or the browser blocks it
        var sheet = kind === 'print' ? window.open('', '_blank') : null;
        if (sheet) sheet.document.write('<p style="font-family:sans-serif">Preparing every matching record…</p>');
        button.classList.add('disabled');
        button.setAttribute('aria-busy', 'true');
        say('Preparing every matching record…');

        fetch(url, options).then(function (response) {
            if (!response.ok) {
                return response.json().catch(function () { return {}; }).then(function (body) {
                    throw new Error(body.message || 'The export could not be made.');
                });
            }
            var name = /filename="?([^";]+)"?/.exec(response.headers.get('Content-Disposition') || '');
            return response.blob().then(function (blob) {
                var link = URL.createObjectURL(blob);
                if (sheet) {
                    sheet.location.href = link;
                } else {
                    var a = document.createElement('a');
                    a.href = link;
                    a.download = name ? name[1] : 'export.' + kind;
                    document.body.appendChild(a);
                    a.click();
                    a.remove();
                }
                setTimeout(function () { URL.revokeObjectURL(link); }, 60000);
            });
        }).catch(function (error) {
            if (sheet) sheet.close();
            say(error.message, true);
        }).then(function () {
            button.classList.remove('disabled');
            button.removeAttribute('aria-busy');
        });
    }

    document.addEventListener('click', function (event) {
        var button = event.target.closest && event.target.closest('.buttons-html5, .buttons-print, .buttons-excel, .buttons-csv, .buttons-pdf');
        if (!button) return;
        var kind = kindOf(button);
        var api = kind && tableOf(button);
        if (!api) return;
        var settings = api.settings()[0];
        if (!settings.oFeatures.bServerSide || !settings.ajax || typeof settings.ajax === 'function') return;
        event.preventDefault();
        event.stopImmediatePropagation();
        run(api, kind, button);
    }, true);
}());

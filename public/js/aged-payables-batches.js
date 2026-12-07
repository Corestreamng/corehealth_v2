/**
 * Aged Payables → Credit Batches: pay the supplier of a batch received on credit without a PO.
 * Posts to /accounting/reports/batch-payables/{batch}/pay (SupplierBatchPaymentController@store).
 */
(function ($) {
    'use strict';

    var naira = function (n) {
        return '₦' + (parseFloat(n) || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    };

    function preview() {
        var amount = parseFloat($('#pay_batch_amount').val()) || 0;
        var method = $('#pay_batch_method').val();
        var bank = $('#pay_batch_bank option:selected').val() ? $('#pay_batch_bank option:selected').text() : 'Bank Account (1020)';
        var credit = method === 'cash' ? 'Cash in Hand (1010)' : bank;
        $('#pay_batch_bank_group').toggle(method !== 'cash');
        $('#pay_batch_bank').prop('required', method !== 'cash');
        $('#pay_batch_preview').html(
            '<div class="font-weight-bold text-uppercase text-muted mb-1" style="font-size:0.7rem;">Ledger impact</div>' +
            '<div class="d-flex justify-content-between"><span><strong>DR</strong> Accounts Payable (2100) · ' + $('#pay_batch_supplier').text() + '</span><strong class="text-success">' + naira(amount) + '</strong></div>' +
            '<div class="d-flex justify-content-between"><span><strong>CR</strong> ' + credit + '</span><strong class="text-danger">' + naira(amount) + '</strong></div>'
        );
    }

    $(document).on('click', '.pay-batch-btn', function () {
        var $b = $(this);
        var $m = $('#payBatchModal');
        $m.data('batch-id', $b.data('id'));
        $('#pay_batch_supplier').text($b.data('supplier'));
        $('#pay_batch_number').text($b.data('batch'));
        $('#pay_batch_balance').text(naira($b.data('balance')));
        $('#pay_batch_amount').val(parseFloat($b.data('balance')).toFixed(2)).attr('max', $b.data('balance'));
        preview();
        $m.modal('show');
    });

    $(document).on('change input', '#pay_batch_method, #pay_batch_bank, #pay_batch_amount', preview);

    $(document).on('submit', '#payBatchForm', function (e) {
        e.preventDefault();
        var $m = $('#payBatchModal');
        var $btn = $('#pay_batch_submit').prop('disabled', true);
        $.ajax({
            url: $m.data('url') + '/' + $m.data('batch-id') + '/pay',
            method: 'POST',
            data: $(this).serialize() + '&_token=' + encodeURIComponent($m.data('token')),
            headers: { Accept: 'application/json' }
        }).done(function (res) {
            $m.modal('hide');
            alert(res.message);
            window.location.reload();
        }).fail(function (xhr) {
            $btn.prop('disabled', false);
            var r = xhr.responseJSON || {};
            alert(r.errors ? Object.values(r.errors).flat().join('\n') : (r.message || 'The payment could not be recorded.'));
        });
    });
})(jQuery);

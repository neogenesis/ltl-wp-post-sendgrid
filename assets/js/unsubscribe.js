/* global ltlUnsubscribe, jQuery */
(function ($) {
    'use strict';

    // Bail early if the shortcode is not on this page
    if (!$('#ltl-unsub-btn').length) {
        return;
    }

    var cfg = ltlUnsubscribe;

    function showNotice(msg, type) {
        $('#ltl-unsub-notice')
            .removeClass('is-error is-info')
            .addClass(type === 'error' ? 'is-error' : 'is-info')
            .html(msg)
            .show();
    }

    function hideNotice() {
        $('#ltl-unsub-notice').hide().html('');
    }

    function showSuccess() {
        $('#ltl-unsub-form-area').hide();
        $('#ltl-unsub-success-area').fadeIn(300);
    }

    function setLoading(loading) {
        var $btn = $('#ltl-unsub-btn');
        if (loading) {
            $btn.prop('disabled', true).text(cfg.i18n.loading);
        } else {
            $btn.prop('disabled', false).text('Unsubscribe');
        }
    }

    $(document).on('click', '#ltl-unsub-btn', function () {
        hideNotice();

        var email = $.trim($('#ltl-unsub-email').val());

        if (!email || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
            showNotice(cfg.i18n.invalid_email, 'error');
            return;
        }

        setLoading(true);

        $.post(cfg.ajax_url, {
            action: 'ltl_unsubscribe_contact',
            nonce:  cfg.nonce,
            email:  email
        })
        .done(function (res) {
            if (res.success) {
                showSuccess();
            } else {
                var msg = (res.data && res.data.message) ? res.data.message : cfg.i18n.error;
                showNotice(msg, 'error');
                setLoading(false);
            }
        })
        .fail(function () {
            showNotice(cfg.i18n.error, 'error');
            setLoading(false);
        });
    });

}(jQuery));

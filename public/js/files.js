// Management page: live "deleted in" countdown and AJAX delete with a confirmation dialog.
(function ($) {
    'use strict';

    var modal = new bootstrap.Modal(document.getElementById('delete-modal'));
    var $confirm = $('#delete-confirm');
    var pending = null; // { url, $row }

    // Show times in the visitor's own timezone; the server stores and sends UTC.
    $('[data-datetime]').each(function () {
        $(this).text(new Date($(this).data('datetime')).toLocaleString());
    });

    function refreshCountdowns() {
        $('[data-expires]').each(function () {
            var left = App.timeLeft($(this).data('expires'));
            $(this).text(left || 'Deleting now…').toggleClass('text-danger', !left);
        });
    }
    refreshCountdowns();
    setInterval(refreshCountdowns, 30000);

    $('#files-body').on('click', '.js-delete', function () {
        var $btn = $(this);
        pending = { url: $btn.data('url'), $row: $btn.closest('tr') };
        $('#delete-modal-name').text($btn.data('name')); // .text(): the name is user input
        modal.show();
    });

    $confirm.on('click', function () {
        if (!pending) return;
        var job = pending;
        $confirm.prop('disabled', true).text('Deleting…');

        $.ajax({ url: job.url, type: 'DELETE' })
            .done(function () {
                removeRow(job.$row);
                showAlert('success', 'File deleted. A notification has been queued.');
            })
            .fail(function (xhr) {
                // 404/409: someone (or the scheduler) deleted it first. The row is stale either way.
                if (xhr.status === 404 || xhr.status === 409) {
                    removeRow(job.$row);
                    showAlert('info', 'This file had already been deleted.');
                } else {
                    showAlert('danger', App.errorMessage(xhr));
                }
            })
            .always(function () {
                modal.hide();
                pending = null;
                $confirm.prop('disabled', false).text('Delete file');
            });
    });

    function removeRow($row) {
        $row.fadeOut(200, function () {
            $row.remove();
            if (!$('#files-body tr[data-id]').length) $('#empty-row').removeClass('d-none');
        });
    }

    function showAlert(tone, text) {
        var $alert = $('<div class="alert alert-dismissible fade show" role="alert"></div>')
            .addClass('alert-' + tone)
            .text(text)
            .append('<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>');
        $('#alerts').empty().append($alert);
    }
})(jQuery);

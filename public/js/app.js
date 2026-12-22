// Shared helpers for the upload and management pages.
(function ($) {
    'use strict';

    // Every jQuery AJAX request carries the CSRF token (Laravel's VerifyCsrfToken reads X-CSRF-TOKEN).
    $.ajaxSetup({
        headers: {
            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
            'Accept': 'application/json'
        }
    });

    window.App = {
        formatBytes: function (bytes) {
            if (bytes < 1024) return bytes + ' B';
            if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB';
            return (bytes / 1024 / 1024).toFixed(1) + ' MB';
        },

        // "23 h 59 min", "4 min", or null once the time is up.
        timeLeft: function (isoDate) {
            var ms = new Date(isoDate).getTime() - Date.now();
            if (ms <= 0) return null;
            var minutes = Math.ceil(ms / 60000);
            var h = Math.floor(minutes / 60);
            var m = minutes % 60;
            if (h === 0) return m + ' min';
            return m === 0 ? h + ' h' : h + ' h ' + m + ' min';
        },

        // Turns a failed $.ajax call into a sentence for the user.
        errorMessage: function (xhr) {
            var json = xhr.responseJSON || {};
            if (xhr.status === 422 && json.errors) {
                var first = Object.keys(json.errors)[0];
                return json.errors[first][0];
            }
            if (xhr.status === 413) return 'The file is too large.';
            if (xhr.status === 419) return 'Your session expired. Reload the page and try again.';
            if (xhr.status === 429) return 'Too many requests at once. Wait a minute and try again.';
            if (json.message && xhr.status < 500) return json.message;
            if (xhr.status === 0) return 'Network error. Check your connection and try again.';
            return 'Something went wrong on the server. Try again in a moment.';
        }
    };
})(jQuery);

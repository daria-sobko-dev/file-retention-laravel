// Async uploader: drag and drop or file picker, one request per file,
// a progress bar and a status line for each file.
(function ($) {
    'use strict';

    var $zone = $('#dropzone');
    var $input = $('#file-input');
    var $list = $('#upload-list');
    var uploadUrl = $zone.data('upload-url');
    var maxBytes = Number($zone.data('max-bytes'));
    var allowed = ['pdf', 'docx'];
    var MAX_PARALLEL = 2;
    var MAX_RATE_LIMIT_RETRIES = 3;
    var queue = [];
    var active = 0;

    // Open the file picker on click or keyboard.
    $zone.on('click', function () { $input.trigger('click'); });
    $zone.on('keydown', function (e) {
        if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); $input.trigger('click'); }
    });
    $input.on('click', function (e) { e.stopPropagation(); });
    $input.on('change', function () {
        addFiles(this.files);
        this.value = ''; // allow picking the same file again
    });

    // Drag and drop.
    $zone.on('dragenter dragover', function (e) {
        e.preventDefault();
        $zone.addClass('is-dragover');
    });
    $zone.on('dragleave dragend drop', function (e) {
        e.preventDefault();
        $zone.removeClass('is-dragover');
    });
    $zone.on('drop', function (e) {
        addFiles(e.originalEvent.dataTransfer.files);
    });

    function addFiles(fileList) {
        $.each(fileList, function (_, file) {
            var $item = renderItem(file);
            var problem = checkFile(file);
            if (problem) {
                setStatus($item, 'danger', problem);
                return;
            }
            queue.push({ file: file, $item: $item });
        });
        next();
    }

    // Quick check in the browser to save a pointless upload. The server checks again by content.
    function checkFile(file) {
        var ext = (file.name.split('.').pop() || '').toLowerCase();
        if (allowed.indexOf(ext) === -1) return 'Only PDF and DOCX files are allowed.';
        if (file.size > maxBytes) return 'The file is larger than ' + Math.round(maxBytes / 1024 / 1024) + ' MB.';
        if (file.size === 0) return 'The file is empty.';
        return null;
    }

    function next() {
        while (active < MAX_PARALLEL && queue.length) {
            upload(queue.shift());
        }
    }

    function upload(job) {
        active++;
        var data = new FormData();
        data.append('file', job.file);
        setStatus(job.$item, 'secondary', 'Uploading…');

        $.ajax({
            url: uploadUrl,
            type: 'POST',
            data: data,
            processData: false,
            contentType: false,
            xhr: function () {
                var xhr = $.ajaxSettings.xhr();
                xhr.upload.addEventListener('progress', function (e) {
                    if (e.lengthComputable) setProgress(job.$item, Math.round(e.loaded / e.total * 100));
                });
                return xhr;
            }
        }).done(function (res) {
            setProgress(job.$item, 100, 'bg-success');
            var expires = new Date(res.file.expires_at).toLocaleString();
            setStatus(job.$item, 'success', 'Uploaded. It will be deleted on ' + expires + '.');
        }).fail(function (xhr) {
            // Rate limited (more than 60 uploads a minute): wait as long as the server asks, then retry.
            if (xhr.status === 429 && (job.retries || 0) < MAX_RATE_LIMIT_RETRIES) {
                job.retries = (job.retries || 0) + 1;
                var wait = parseInt(xhr.getResponseHeader('Retry-After'), 10) || 10;
                setProgress(job.$item, 0);
                setStatus(job.$item, 'secondary', 'Waiting ' + wait + ' s before retrying…');
                setTimeout(function () { queue.push(job); next(); }, wait * 1000);
                return;
            }
            setProgress(job.$item, 100, 'bg-danger');
            setStatus(job.$item, 'danger', App.errorMessage(xhr));
        }).always(function () {
            active--;
            next();
        });
    }

    function renderItem(file) {
        // .text() everywhere: file names are user input and must never be parsed as HTML.
        var $item = $('<li class="list-group-item"></li>');
        var $top = $('<div class="d-flex justify-content-between gap-3 mb-2"></div>');
        $top.append($('<span class="file-name fw-medium"></span>').text(file.name));
        $top.append($('<span class="text-body-secondary text-nowrap"></span>').text(App.formatBytes(file.size)));
        var $bar = $('<div class="progress mb-2" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><div class="progress-bar" style="width:0%"></div></div>');
        $item.append($top, $bar, $('<div class="small status"></div>'));
        $list.prepend($item);
        return $item;
    }

    function setProgress($item, percent, extraClass) {
        var $bar = $item.find('.progress-bar').css('width', percent + '%');
        $item.find('.progress').attr('aria-valuenow', percent);
        if (extraClass) $bar.addClass(extraClass);
    }

    function setStatus($item, tone, text) {
        $item.find('.status').attr('class', 'small status text-' + tone).text(text);
        if (tone === 'danger' && $item.find('.progress-bar').width() === 0) $item.find('.progress').addClass('d-none');
    }
})(jQuery);

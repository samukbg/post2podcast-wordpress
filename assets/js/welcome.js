/* Post2Podcast: Welcome screen. Uses the same AJAX endpoints as the post editor. */
jQuery(function ($) {
    if (typeof post2podcast_welcome === 'undefined') {
        return;
    }
    var cfg = post2podcast_welcome;
    var POLL_MS = 5000;
    var MAX_WAIT_MS = 20 * 60 * 1000;

    function formatElapsed(ms) {
        var s = Math.floor(ms / 1000);
        var m = Math.floor(s / 60);
        s = s % 60;
        return m + ':' + (s < 10 ? '0' : '') + s;
    }

    function showDone($row, data) {
        var $cell = $row.find('.post2podcast-welcome-action');
        var $audio = $('<audio controls preload="metadata"></audio>').attr('src', data.audio_url);
        var $link = $('<a target="_blank" rel="noopener noreferrer"></a>').attr('href', data.permalink || '#').text(cfg.text_view);
        var $msg = $('<div class="post2podcast-welcome-status is-done"></div>').text(cfg.text_done);
        $cell.empty().append($audio, ' ', data.permalink ? $link : '', $msg);
    }

    function showError($row, message) {
        var $btn = $row.find('.post2podcast-create-episode');
        $btn.prop('disabled', false).text(cfg.text_retry).addClass('button-primary');
        $row.find('.post2podcast-welcome-status').addClass('is-error').text(cfg.text_failed + ' ' + (message || ''));
    }

    function poll($row, postId, startedAt) {
        var $status = $row.find('.post2podcast-welcome-status');
        var timer = setInterval(function () {
            var elapsed = Date.now() - startedAt;
            if (elapsed > MAX_WAIT_MS) {
                clearInterval(timer);
                $status.removeClass('is-error').text(cfg.text_timeout);
                return;
            }
            $.post(cfg.ajax_url, {
                action: 'post2podcast_get_generation_status',
                post_id: postId,
                nonce: cfg.nonce
            }).done(function (response) {
                if (!response || !response.success) {
                    return; // transient problem: keep polling
                }
                var data = response.data || {};
                if (data.status === 'completed' && data.audio_url) {
                    clearInterval(timer);
                    data.permalink = $row.attr('data-permalink') || '';
                    showDone($row, data);
                } else if (data.status === 'failed') {
                    clearInterval(timer);
                    showError($row, data.error);
                } else {
                    $status.removeClass('is-error').text(cfg.text_working + ' ' + cfg.text_elapsed + ' ' + formatElapsed(elapsed));
                }
            });
        }, POLL_MS);
    }

    $(document).on('click', '.post2podcast-create-episode', function () {
        var $btn = $(this);
        var $row = $btn.closest('tr');
        var postId = $btn.data('post-id');
        if ($btn.prop('disabled') && !$btn.data('resume')) {
            return;
        }
        $btn.prop('disabled', true).removeClass('button-primary').text(cfg.text_starting);
        $row.find('.post2podcast-welcome-status').removeClass('is-error is-done').text('');

        $.post(cfg.ajax_url, {
            action: 'post2podcast_start_audio_generation',
            post_id: postId,
            nonce: cfg.nonce
        }).done(function (response) {
            if (response && response.success) {
                $row.find('.post2podcast-welcome-status').text(cfg.text_working);
                poll($row, postId, Date.now());
            } else {
                showError($row, response && response.data ? response.data.message : '');
            }
        }).fail(function (xhr) {
            var msg = xhr && xhr.responseJSON && xhr.responseJSON.data ? xhr.responseJSON.data.message : xhr.statusText;
            showError($row, msg);
        });
    });

    // Rows that were already generating when the page loaded: resume polling.
    $('.post2podcast-create-episode[data-resume="1"]').each(function () {
        var $btn = $(this);
        var $row = $btn.closest('tr');
        $row.find('.post2podcast-welcome-status').text(cfg.text_working);
        poll($row, $btn.data('post-id'), Date.now());
    });

    // Step 2: auto-generate on publish.
    $('#post2podcast-welcome-auto').on('change', function () {
        var $box = $(this);
        var $status = $('.post2podcast-welcome-toggle-status');
        var enabled = $box.is(':checked');
        $box.prop('disabled', true);
        $.post(cfg.ajax_url, {
            action: 'post2podcast_toggle_auto_generation',
            enabled: enabled ? 1 : 0,
            nonce: cfg.toggle_nonce
        }).done(function (response) {
            if (response && response.success) {
                $box.prop('checked', !!response.data.enabled);
                $status.removeClass('is-error').text(cfg.text_saved);
            } else {
                $box.prop('checked', !enabled);
                $status.addClass('is-error').text(cfg.text_error);
            }
        }).fail(function () {
            $box.prop('checked', !enabled);
            $status.addClass('is-error').text(cfg.text_error);
        }).always(function () {
            $box.prop('disabled', false);
            setTimeout(function () { $status.text(''); }, 3000);
        });
    });
});

/* Post2Podcast: dismiss handling for the plugin's own admin notices. */
jQuery(function ($) {
    if (typeof post2podcast_notices === 'undefined') {
        return;
    }

    function remember(notice) {
        return $.post(post2podcast_notices.ajax_url, {
            action: 'post2podcast_dismiss_notice',
            notice: notice,
            nonce: post2podcast_notices.nonce
        });
    }

    // The core "X" button on our dismissible notices.
    $(document).on('click', '.post2podcast-notice .notice-dismiss', function () {
        var notice = $(this).closest('.post2podcast-notice').data('notice');
        if (notice) {
            remember(notice);
        }
    });

    // Review request buttons.
    $(document).on('click', '.post2podcast-review-notice [data-review-action]', function (e) {
        var $el = $(this);
        var action = $el.data('review-action');
        if (!$el.is('a')) {
            e.preventDefault();
        }
        remember(action);
        $el.closest('.post2podcast-notice').slideUp(150);
    });
});

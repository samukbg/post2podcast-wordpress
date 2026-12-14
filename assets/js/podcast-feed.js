/* Post2Podcast: podcast feed settings (copy feed URL, cover art picker). */
jQuery(function ($) {
    // Copy feed URL.
    $(document).on('click', '.post2podcast-copy-feed', function () {
        var $btn = $(this);
        var input = document.getElementById($btn.data('copy-target'));
        if (!input) {
            return;
        }
        var original = $btn.data('original') || $btn.text();
        $btn.data('original', original);
        function done() {
            $btn.text($btn.data('copied-text') || 'Copied!');
            setTimeout(function () { $btn.text(original); }, 2000);
        }
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(input.value).then(done, function () {
                input.select();
                document.execCommand('copy');
                done();
            });
        } else {
            input.select();
            document.execCommand('copy');
            done();
        }
    });

    // Cover art from the Media Library.
    var frame = null;
    var $field = $('.post2podcast-cover-field');
    if (!$field.length) {
        return;
    }
    var $input = $field.find('input[type="hidden"]');
    var $preview = $field.find('.post2podcast-cover-preview');
    var $remove = $field.find('.post2podcast-cover-remove');
    var $warning = $field.find('.post2podcast-cover-warning');
    var i18n = window.post2podcast_feed_i18n || {};

    function save() {
        // settings.js saves the whole form over AJAX on submit.
        $field.closest('form').trigger('submit');
    }

    function validate(att) {
        var problems = [];
        if (att.mime !== 'image/jpeg' && att.mime !== 'image/png') {
            problems.push(i18n.format || 'The cover must be a JPG or PNG file.');
        }
        if (att.width !== att.height) {
            problems.push((i18n.square || 'The cover must be square (this one is %1$d x %2$d pixels).').replace('%1$d', att.width).replace('%2$d', att.height));
        } else if (att.width < 1400 || att.width > 3000) {
            problems.push((i18n.size || 'The cover must be between 1400 x 1400 and 3000 x 3000 pixels (this one is %1$d x %2$d).').replace('%1$d', att.width).replace('%2$d', att.height));
        }
        return problems;
    }

    $field.on('click', '.post2podcast-cover-select', function (e) {
        e.preventDefault();
        if (typeof wp === 'undefined' || !wp.media) {
            return;
        }
        if (!frame) {
            var $btn = $(this);
            frame = wp.media({
                title: $btn.data('title'),
                button: { text: $btn.data('button') },
                library: { type: ['image/jpeg', 'image/png'] },
                multiple: false
            });
            frame.on('select', function () {
                var att = frame.state().get('selection').first().toJSON();
                $input.val(att.id);
                $preview.html($('<img alt="" />').attr('src', att.url));
                $remove.show();
                var problems = validate(att);
                if (problems.length) {
                    $warning.find('p').text(problems.join(' '));
                    $warning.show();
                } else {
                    $warning.hide();
                }
                save();
            });
        }
        frame.open();
    });

    $field.on('click', '.post2podcast-cover-remove', function (e) {
        e.preventDefault();
        $input.val('');
        $preview.empty();
        $remove.hide();
        $warning.find('p').text(i18n.missing || 'No cover art yet. Apple Podcasts and Spotify will not accept the podcast without it.');
        $warning.show();
        save();
    });
});

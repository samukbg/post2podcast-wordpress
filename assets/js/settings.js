jQuery(document).ready(function($) {
    // Handle subscribe button click for Stripe checkout
    $(document).on('click', '#post2podcast-subscribe-button', function(e) {
        e.preventDefault();
        
        var $button = $(this);
        var $spinner = $('#post2podcast-subscribe-spinner');
        var $message = $('#post2podcast-subscribe-message');
        
        // Check if checkout URL is available
        if (!post2podcast_settings_data.checkout_api_url) {
            $message.html('<div style="color: red; font-size: 13px;">Checkout service is not available. Please check your plugin configuration.</div>');
            return;
        }
        
        // Check if this is a self-hosted setup (which doesn't support Stripe checkout)
        // Use the flag passed from PHP, or fallback to URL check if flag is missing
        var isSelfHosted = post2podcast_settings_data.is_self_hosted;
        if (isSelfHosted === undefined) {
             // Fallback logic if variable not present
             isSelfHosted = (post2podcast_settings_data.checkout_api_url && post2podcast_settings_data.checkout_api_url.indexOf('post2podcast.fly.dev') === -1);
        }

        if (isSelfHosted) {
            $message.html('<div style="color: orange; font-size: 13px;">Stripe checkout is not available with self-hosted servers. Unlimited credits are already included with self-hosting.</div>');
            return;
        }
        
        // Disable button and show loading state
        $button.prop('disabled', true);
        $button.html('<span class="dashicons dashicons-update" style="animation: spin 1s linear infinite;"></span> ' + post2podcast_settings_data.text_creating_session);
        $spinner.addClass('is-active').show();
        $message.empty();
        
        // Prepare checkout data
        var checkoutData = {
            wp_user_id: String(post2podcast_settings_data.current_user_id),
            wp_user_email: String(post2podcast_settings_data.user_email),
            wp_site_url: String(post2podcast_settings_data.site_url)
        };
        
        // Validate required data
        if (!checkoutData.wp_user_id || !checkoutData.wp_user_email || !checkoutData.wp_site_url) {
            $message.html('<div style="color: red; font-size: 13px;">Missing required user information. Please refresh the page and try again.</div>');
            $button.prop('disabled', false);
            $button.html('<span class="dashicons dashicons-arrow-up-alt"></span> Upgrade to PRO');
            $spinner.removeClass('is-active').hide();
            return;
        }
        
        // Create checkout session
        $.ajax({
            url: post2podcast_settings_data.checkout_api_url,
            type: 'POST',
            contentType: 'application/json',
            data: JSON.stringify(checkoutData),
            timeout: 30000, // 30 second timeout
            success: function(response) {
                if (response.checkout_url) {
                    $button.html('<span class="dashicons dashicons-external"></span> ' + post2podcast_settings_data.text_redirecting);
                    $message.html('<div style="color: #0073aa; font-size: 13px;">' + post2podcast_settings_data.text_redirecting + '</div>');
                    
                    // Redirect to Stripe checkout
                    setTimeout(function() {
                        window.location.href = response.checkout_url;
                    }, 1000);
                } else {
                    throw new Error('No checkout URL received from server');
                }
            },
            error: function(xhr, textStatus, errorThrown) {
                console.error('Checkout error:', errorThrown);
                var errorMessage = post2podcast_settings_data.text_error_creating_session;
                
                if (xhr.responseJSON && xhr.responseJSON.detail) {
                    errorMessage = xhr.responseJSON.detail;
                } else if (xhr.responseText) {
                    try {
                        var errorData = JSON.parse(xhr.responseText);
                        if (errorData.message) {
                            errorMessage = errorData.message;
                        }
                    } catch (e) {
                        // Use default error message
                    }
                }
                
                $message.html('<div style="color: red; font-size: 13px;">' + errorMessage + '</div>');
                
                // Reset button state
                $button.prop('disabled', false);
                $button.html('<span class="dashicons dashicons-arrow-up-alt"></span> Upgrade to PRO');
                $spinner.removeClass('is-active').hide();
            }
        });
    });

    // "Upgrade to Pro" buttons in the upgrade banner use the existing checkout button.
    $(document).on('click', '.post2podcast-upgrade-cta', function(e) {
        var $subscribe = $('#post2podcast-subscribe-button');
        if ($subscribe.length && !$subscribe.prop('disabled')) {
            e.preventDefault();
            $('html, body').animate({ scrollTop: $subscribe.offset().top - 120 }, 200);
            $subscribe.trigger('click');
        }
    });

    // Arriving from an "Upgrade to Pro" button on another screen: start checkout.
    if (/[?&]post2podcast_upgrade=1(&|$)/.test(window.location.search)) {
        var $subscribeOnLoad = $('#post2podcast-subscribe-button');
        if ($subscribeOnLoad.length) {
            // Drop the flag so reloading the page does not open checkout again.
            try {
                var cleanUrl = new URL(window.location.href);
                cleanUrl.searchParams.delete('post2podcast_upgrade');
                window.history.replaceState(null, '', cleanUrl.toString());
            } catch (err) {}
            $('html, body').animate({ scrollTop: $subscribeOnLoad.offset().top - 120 }, 200);
            $subscribeOnLoad.trigger('click');
        }
    }

    $(document).on('click', '#post2podcast-bulk-generate-button', function() {
        if ($(this).prop('disabled')) {
            alert('You don\'t have enough credits to perform bulk generation. Please subscribe for more credits or check your current plan.');
            return false;
        }
        
        var postIds = [];
        $('input[name="post[]"]:checked').each(function() {
            postIds.push($(this).val());
        });

        if (postIds.length === 0) {
            alert('Please select at least one post.');
            return;
        }

        var $button = $(this);
        $button.prop('disabled', true).text('Generating...');
        alert('Bulk generation process started. This may take some time. The page will update as posts are processed.');

        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'post2podcast_bulk_start_generation',
                nonce: $('#post2podcast_settings_nonce').val() || (typeof post2podcast_settings !== 'undefined' ? post2podcast_settings.nonce : ''),
                post_ids: postIds
            },
            success: function(response) {
                if (response.success) {
                    startBulkPolling(postIds);
                } else {
                    alert('Error starting bulk generation: ' + response.data.message);
                    $button.prop('disabled', false).text('Bulk Generate');
                }
            },
            error: function() {
                alert('An unexpected error occurred while starting bulk generation.');
                $button.prop('disabled', false).text('Bulk Generate');
            }
        });
    });

    var bulkPollingInterval = null;

    function startBulkPolling(postIds) {
        if (bulkPollingInterval) {
            clearInterval(bulkPollingInterval);
        }

        bulkPollingInterval = setInterval(function() {
            pollBulkGenerationStatus(postIds);
        }, 5000);
    }

    function pollBulkGenerationStatus(postIds) {
        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'post2podcast_bulk_get_status',
                nonce: $('#post2podcast_settings_nonce').val() || (typeof post2podcast_settings !== 'undefined' ? post2podcast_settings.nonce : ''),
                post_ids: postIds
            },
            success: function(response) {
                if (response.success) {
                    var allDone = true;
                    for (var postId in response.data.statuses) {
                        var postStatus = response.data.statuses[postId];
                        var $statusCell = $('tr[data-post-id="' + postId + '"] .podcast-status');
                        
                        if (postStatus.status === 'completed') {
                            $statusCell.html('<span style="color: green;">Generated: <a href="' + postStatus.audio_url + '" target="_blank">View Audio</a></span><br><button type="button" class="button-link-delete post2podcast-delete-audio" data-post-id="' + postId + '">Delete Audio</button>');
                        } else if (postStatus.status === 'failed') {
                            $statusCell.html('<span style="color: red;">Failed: ' + postStatus.error + '</span>');
                        } else if (postStatus.status === 'processing') {
                            $statusCell.html('<span>Processing...</span>');
                            allDone = false;
                        } else if (postStatus.status === 'queued') {
                            $statusCell.html('<span>Queued...</span>');
                            allDone = false;
                        } else {
                            $statusCell.html('<span>' + postStatus.status + '</span>');
                            allDone = false;
                        }
                    }

                    if (allDone) {
                        clearInterval(bulkPollingInterval);
                        $('#post2podcast-bulk-generate-button').prop('disabled', false).text('Bulk Generate');
                        alert('Bulk generation completed.');
                        updateCreditDisplayBulk();
                    }
                }
            },
            error: function() {
                // Don't stop polling on error, just try again next time.
                console.log('Error polling bulk generation status.');
            }
        });
    }

    function updateCreditDisplayBulk() {
        // Refresh the entire page to get updated credit information
        // This is simpler than making an AJAX call and reconstructing the display
        setTimeout(function() {
            window.location.reload();
        }, 500);
    }

    // Handle pagination clicks
    $(document).on('click', '.tablenav-pages a', function(e) {
        e.preventDefault();
        // The page will be reloaded with the new paged parameter,
        // so no AJAX call is needed here.
        window.location.href = $(this).attr('href');
    });

    // Handle delete button click
    $(document).on('click', '.post2podcast-delete-audio', function() {
        if (!confirm('Are you sure you want to delete this audio?')) {
            return;
        }

        var $button = $(this);
        var postId = $button.data('post-id');
        var $statusCell = $button.closest('.podcast-status');

        $statusCell.html('<span>Deleting...</span>');

        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'post2podcast_bulk_delete_audio',
                nonce: $('#post2podcast_settings_nonce').val() || (typeof post2podcast_settings !== 'undefined' ? post2podcast_settings.nonce : ''),
                post_id: postId
            },
            success: function(response) {
                if (response.success) {
                    $statusCell.html('<span>Not Generated</span>');
                } else {
                    $statusCell.html('<span style="color: red;">Error: ' + response.data.message + '</span>');
                }
            },
            error: function() {
                $statusCell.html('<span style="color: red;">An unexpected error occurred.</span>');
            }
        });
    });

    function toggleElevenLabsSettings() {
        if ($('#elevenlabs_enabled').is(':checked')) {
            $('.elevenlabs-dependent-field').show();
            // Show ElevenLabs voice fields, hide Kokoro
            $('.elevenlabs-voice-fields').show();
            $('.kokoro-voice-fields').hide();
            // Enable ElevenLabs inputs, disable Kokoro selects
            $('#post2podcast_voice1_elevenlabs, #post2podcast_voice2_elevenlabs').prop('disabled', false);
            $('#post2podcast_voice1_kokoro, #post2podcast_voice2_kokoro').prop('disabled', true);
        } else {
            $('.elevenlabs-dependent-field').hide();
            // Hide ElevenLabs voice fields, show Kokoro
            $('.elevenlabs-voice-fields').hide();
            $('.kokoro-voice-fields').show();
            // Disable ElevenLabs inputs, enable Kokoro selects
            $('#post2podcast_voice1_elevenlabs, #post2podcast_voice2_elevenlabs').prop('disabled', true);
            $('#post2podcast_voice1_kokoro, #post2podcast_voice2_kokoro').prop('disabled', false);
        }
    }
    $('#elevenlabs_enabled').on('change', toggleElevenLabsSettings);
    toggleElevenLabsSettings(); // Run on load

    // Save settings on form submit or checkbox change
    var autosaveTimer;
    var $settingsForm = $('form[action="options.php"]');

    $settingsForm.on('submit', function(e) {
        e.preventDefault();
        var $submitBtn = $('#submit');
        saveSettings($(this), $submitBtn);
    });

    $settingsForm.on('change', 'input[type="checkbox"], input[type="radio"], select', function(e) {
        var $form = $(this).closest('form');
        var $submitBtn = $('#submit');
        saveSettings($form, $submitBtn);
    });

    $settingsForm.on('input', 'input[type="text"], input[type="password"], input[type="email"], textarea', function(e) {
        var $form = $(this).closest('form');
        var $submitBtn = $('#submit');
        clearTimeout(autosaveTimer);
        autosaveTimer = setTimeout(function() {
            saveSettings($form, $submitBtn);
        }, 1500);
    });

    function showNotice(message, isSuccess) {
        $('.post2podcast-save-notice').remove();
        var noticeClass = isSuccess ? 'notice-success' : 'notice-error';
        var icon = isSuccess ? '✓ ' : '✕ ';
        var $notice = $('<div class="notice ' + noticeClass + ' is-dismissible post2podcast-save-notice" style="margin: 15px 0;"><p><strong>' + icon + message + '</strong></p></div>');
        
        var $anchor = $settingsForm.length ? $settingsForm : $('.wrap h1');
        if ($settingsForm.length) {
            $settingsForm.before($notice);
        } else {
            $('.wrap h1').after($notice);
        }

        setTimeout(function() {
            $notice.fadeOut(500, function() {
                $(this).remove();
            });
        }, 4000);
    }

    function saveSettings($form, $submitBtn) {
        if ($form.length === 0) return;
        var originalText = $submitBtn.data('original-text') || $submitBtn.val() || 'Save Changes';
        if (!$submitBtn.data('original-text')) {
            $submitBtn.data('original-text', originalText);
        }

        $submitBtn.val('Saving...').prop('disabled', true);
        
        $.ajax({
            url: $form.attr('action') || 'options.php',
            type: 'POST',
            data: $form.serialize(),
            success: function() {
                $submitBtn.val('✓ Saved!');
                showNotice('Settings saved successfully.', true);
                setTimeout(function() {
                    $submitBtn.val(originalText).prop('disabled', false);
                }, 1500);
            },
            error: function(xhr, status, error) {
                $submitBtn.val('Error!').prop('disabled', false);
                showNotice('Failed to save settings: ' + (error || 'Please try again.'), false);
                setTimeout(function() {
                    $submitBtn.val(originalText).prop('disabled', false);
                }, 2000);
            }
        });
    }

});

jQuery(document).ready(function($) {
    var $generateBtn = $('#generate_audio, #regenerate_audio');
    var $deleteBtn = $('#delete_podcast');
    var $deleteGenerationBtn = $('#delete_generation');
    var $deletePreviewBtn = $('#delete_preview');
    var $detectLanguageBtn = $('#detect-language-btn');
    var $detectLanguageSpinner = $('#detect-language-spinner');
    var $spinner = $('.spinner');
    var $statusContainer = $('#generation-status');
    var $statusLog = $('.status-log');
    var $progressBar = $('#post2podcast-progress-bar');
    var $progressBarContainer = $('.post2podcast-progress-bar-container');
    var eventSource = null;
    var generationInProgress = false;
    var progressInterval = null; // For simulated progress
    var lastMessageTime = null; // Track when we last received a message
    var timeoutCheckInterval = null; // For checking message timeout

    function getPostId() {
        var id = $('#post_ID').val();
        if (!id && window.wp && wp.data && wp.data.select && typeof wp.data.select === 'function') {
            try {
                var editor = wp.data.select('core/editor');
                if (editor && typeof editor.getCurrentPostId === 'function') {
                    id = editor.getCurrentPostId();
                }
            } catch (e) {}
        }
        return id || '';
    }

    function getEditorContent() {
        // Try Gutenberg editor store
        if (window.wp && wp.data && wp.data.select && typeof wp.data.select === 'function') {
            try {
                var editor = wp.data.select('core/editor');
                if (editor && typeof editor.getEditedPostContent === 'function') {
                    var content = editor.getEditedPostContent();
                    if (content && typeof content === 'string' && content.trim().length > 0) {
                        return content;
                    }
                }
            } catch (e) {}
        }
        // Try TinyMCE active editor
        if (typeof tinyMCE !== 'undefined' && tinyMCE.activeEditor && !tinyMCE.activeEditor.isHidden()) {
            try {
                var tmceContent = tinyMCE.activeEditor.getContent();
                if (tmceContent && tmceContent.trim().length > 0) {
                    return tmceContent;
                }
            } catch (e) {}
        }
        // Try textarea #content
        var $textarea = $('#content');
        if ($textarea.length && $textarea.val()) {
            return $textarea.val();
        }
        return '';
    }

    function getAjaxUrl() {
        if (typeof post2podcast !== 'undefined' && post2podcast.ajax_url) {
            return post2podcast.ajax_url;
        }
        if (typeof ajaxurl !== 'undefined') {
            return ajaxurl;
        }
        return '/wp-admin/admin-ajax.php';
    }
    
    // Handle delete podcast button click (for existing audio)
    $(document).on('click', '#delete_podcast', function(e) {
        e.preventDefault();
        
        var confirmMsg = (typeof post2podcast !== 'undefined' && post2podcast.confirmDelete) ? post2podcast.confirmDelete : 'Are you sure you want to delete the podcast audio? This cannot be undone.';
        if (!confirm(confirmMsg)) {
            return;
        }
        
        deleteAudio($(this), $('.post2podcast-delete-podcast-spinner'), function() {
            // Remove existing audio player and related controls
            $('.post2podcast-existing-audio-player').remove();
            $('.post2podcast-history-section').remove();
            $('#regenerate_audio').closest('p').remove();
            $('#delete_podcast').closest('p').remove();
            $('#audio-preview-container').hide();
            
            // Reload page to re-render clean initial state
            window.location.reload();
        });
    });
    
    // Handle delete generation button click (during generation)
    $(document).on('click', '#delete_generation', function(e) {
        e.preventDefault();
        
        if (!confirm('Are you sure you want to cancel the generation and delete any audio? This cannot be undone.')) {
            return;
        }
        
        // Stop generation process
        if (eventSource) {
            eventSource.close();
            eventSource = null;
        }

        if (progressInterval) {
            clearInterval(progressInterval);
            progressInterval = null;
        }

        if (timeoutCheckInterval) {
            clearInterval(timeoutCheckInterval);
            timeoutCheckInterval = null;
        }

        generationInProgress = false;
        
        deleteAudio($(this), $('.post2podcast-delete-generation-spinner'), function() {
            // Reset UI after successful deletion
            $statusContainer.hide();
            $progressBarContainer.hide();
            $progressBar.css('width', '0%').text('0%');
            $('#audio-preview-container').hide();
            $('#generate_audio').show().prop('disabled', false);
            $('#regenerate_audio').hide();
            $('#delete_podcast').hide();
            $('.spinner').removeClass('is-active');
            addStatusMessage('Generation cancelled and audio deleted.', 'info');
        });
    });
    
    // Handle delete preview button click (after generation)
    $(document).on('click', '#delete_preview', function(e) {
        e.preventDefault();
        
        if (!confirm(post2podcast.confirmDelete)) {
            return;
        }
        
        deleteAudio($(this), $('.post2podcast-delete-preview-spinner'), function() {
            // Reset UI after successful deletion
            $('#audio-preview-container').hide();
            $('#generate_audio').show().prop('disabled', false);
            $('#regenerate_audio').hide();
            $('#delete_podcast').hide();
        });
    });
    
    // Shared delete function
    function deleteAudio($button, $spinner, successCallback) {
        var postId = getPostId();
        var nonce = (typeof post2podcast !== 'undefined' && post2podcast.nonce) ? post2podcast.nonce : ($('#post2podcast_meta_box_nonce').val() || '');
        
        // Disable the button and show spinner
        $button.prop('disabled', true);
        $spinner.addClass('is-active');
        
        $.ajax({
            url: getAjaxUrl(),
            type: 'POST',
            data: {
                action: 'post2podcast_delete_podcast_audio',
                post_id: postId,
                nonce: nonce
            },
            success: function(response) {
                if (response.success) {
                    if (successCallback && typeof successCallback === 'function') {
                        successCallback();
                    } else {
                        // Default behavior - reload page
                        window.location.reload();
                    }
                } else {
                    alert(response.data.message || 'An error occurred while deleting the podcast.');
                }
            },
            error: function() {
                alert('Failed to delete podcast. Please try again.');
            },
            complete: function() {
                $button.prop('disabled', false);
                $spinner.removeClass('is-active');
            }
        });
    }
    
    // Handle detect language button click
    $(document).on('click', '#detect-language-btn', function(e) {
        e.preventDefault();
        
        var postId = getPostId();
        var nonce = post2podcast.nonce;
        var editorContent = getEditorContent();
        
        if (!postId && !editorContent) {
            alert('Please add some content to the post first.');
            return;
        }
        
        // Disable the button and show spinner
        $detectLanguageBtn.prop('disabled', true);
        $detectLanguageSpinner.addClass('is-active');
        
        $.ajax({
            url: getAjaxUrl(),
            type: 'POST',
            data: {
                action: 'post2podcast_detect_language',
                post_id: postId,
                content: editorContent,
                nonce: nonce
            },
            success: function(response) {
                if (response.success) {
                    var detection = response.data.detection_result;

                    if (detection.language_code) {
                        // Update the UI with detected language
                        var languageInfo = '<p><strong>Detected Language:</strong> ' +
                                         (detection.language_name || detection.language_code) +
                                         ' <span class="language-code">(' + detection.language_code + ')</span></p>';

                        $('#detected-language-info').html(languageInfo);

                        // Automatically select suggested voices if available
                        if (detection.suggested_voices) {
                            console.log('Suggested voices for ' + detection.language_code + ':', detection.suggested_voices);

                            var voice1 = detection.suggested_voices.voice1;
                            var voice2 = detection.suggested_voices.voice2;

                            console.log('Attempting to select voice1:', voice1, 'voice2:', voice2);

                            var isElevenLabs = (typeof post2podcast !== 'undefined' && post2podcast.elevenlabs_enabled) ||
                                               ($('#post2podcast_voice1_elevenlabs').length && !$('#post2podcast_voice1_elevenlabs').prop('disabled') && $('#post2podcast_voice1_elevenlabs').is(':visible'));
                            var $voice1Select = isElevenLabs ? $('#post2podcast_voice1_elevenlabs') : $('#post2podcast_voice1_kokoro');
                            var $voice2Select = isElevenLabs ? $('#post2podcast_voice2_elevenlabs') : $('#post2podcast_voice2_kokoro');

                            var voice1Found = false;
                            var voice2Found = false;

                            // Check if the voices exist in the dropdown and select them
                            // Note: ElevenLabs uses input type="text" while Kokoro uses select.
                            if ($voice1Select.is('input')) {
                                $voice1Select.val(voice1);
                                voice1Found = true;
                            } else if ($voice1Select.find('option[value="' + voice1 + '"]').length > 0) {
                                $voice1Select.val(voice1);
                                voice1Found = true;
                            } else {
                                console.warn('✗ Voice1 "' + voice1 + '" not found in dropdown');
                            }

                            if ($voice2Select.is('input')) {
                                $voice2Select.val(voice2);
                                voice2Found = true;
                            } else if ($voice2Select.find('option[value="' + voice2 + '"]').length > 0) {
                                $voice2Select.val(voice2);
                                voice2Found = true;
                                console.log('✓ Selected voice2: ' + voice2);
                            } else {
                                console.warn('✗ Voice2 "' + voice2 + '" not found in dropdown');
                            }

                            // Trigger change event to validate selection
                            if (voice1Found || voice2Found) {
                                validateVoiceSelection();
                            }

                            // Update the language info to show selected voices
                            if (voice1Found && voice2Found) {
                                languageInfo += '<p class="description" style="color: #28a745; font-weight: 500;">✓ Voices automatically selected: ' +
                                              voice1 + ' and ' + voice2 + '</p>';
                            } else {
                                languageInfo += '<p class="description" style="color: #856404; background: #fff3cd; padding: 8px; border-radius: 3px;">⚠ Some suggested voices were not found. Please select voices manually.</p>';
                            }
                            $('#detected-language-info').html(languageInfo);
                        } else {
                            console.warn('No suggested_voices in detection result');
                            languageInfo += '<p class="description">Please select appropriate voices for this language.</p>';
                            $('#detected-language-info').html(languageInfo);
                        }
                    } else {
                        alert('Language could not be detected: ' + (detection.error || 'Unknown error'));
                    }
                } else {
                    alert(response.data.message || 'Language detection failed.');
                }
            },
            error: function() {
                alert('Failed to detect language. Please try again.');
            },
            complete: function() {
                $detectLanguageBtn.prop('disabled', false);
                $detectLanguageSpinner.removeClass('is-active');
            }
        });
    });
    
    var pollingInterval = null;
    
    $generateBtn.on('click', function() {
        if ($(this).prop('disabled') || generationInProgress) {
            return;
        }

        var postId = getPostId();
        var editorContent = getEditorContent();
        
        // If Gutenberg is dirty, auto-save in background
        if (window.wp && wp.data && wp.data.dispatch && wp.data.select) {
            try {
                var editorSelect = wp.data.select('core/editor');
                if (editorSelect && typeof editorSelect.isEditedPostDirty === 'function' && editorSelect.isEditedPostDirty()) {
                    wp.data.dispatch('core/editor').savePost();
                }
            } catch (e) {}
        }
        
        // Reset UI
        generationInProgress = true;
        $generateBtn.prop('disabled', true);
        $spinner.addClass('is-active');
        $statusContainer.show();
        $statusLog.empty();
        $progressBar.css('width', '0%').text('0%');
        $progressBarContainer.show();

        addStatusMessage('Starting audio generation...', 'info');

        var isElevenLabs = (typeof post2podcast !== 'undefined' && post2podcast.elevenlabs_enabled) ||
                           ($('#post2podcast_voice1_elevenlabs').length && !$('#post2podcast_voice1_elevenlabs').prop('disabled') && $('#post2podcast_voice1_elevenlabs').is(':visible'));
        var voice1 = isElevenLabs ? $('#post2podcast_voice1_elevenlabs').val() : $('#post2podcast_voice1_kokoro').val();
        var voice2 = isElevenLabs ? $('#post2podcast_voice2_elevenlabs').val() : $('#post2podcast_voice2_kokoro').val();
        voice1 = voice1 || '';
        voice2 = voice2 || '';

        // Start the generation job via AJAX
        $.ajax({
            url: getAjaxUrl(),
            type: 'POST',
            data: {
                action: 'post2podcast_start_audio_generation',
                post_id: postId,
                post_content: editorContent,
                nonce: post2podcast.nonce,
                voice1: voice1,
                voice2: voice2
            },
            success: function(response) {
                if (response.success) {
                    addStatusMessage('Generation started in the background. Polling for status...', 'info');
                    // Start polling for the status
                    startPolling(postId);
                } else {
                    addStatusMessage('❌ Error starting generation: ' + response.data.message, 'error');
                    resetUI(false);
                }
            },
            error: function(jqXHR, textStatus, errorThrown) {
                addStatusMessage('❌ Failed to start generation: ' + errorThrown, 'error');
                resetUI(false);
            }
        });
    });

    function startPolling(postId) {
        // Clear any existing polling interval
        if (pollingInterval) {
            clearInterval(pollingInterval);
        }

        // Poll every 5 seconds
        pollingInterval = setInterval(function() {
            pollGenerationStatus(postId);
        }, 5000); 
    }

    function pollGenerationStatus(postId) {
        $.ajax({
            url: getAjaxUrl(),
            type: 'POST',
            data: {
                action: 'post2podcast_get_generation_status',
                post_id: postId,
                nonce: post2podcast.nonce
            },
            success: function(response) {
                var status = response.data.status;
                
                if (response.success) {
                    if (status === 'processing' || status === 'starting') {
                        addStatusMessage('Still processing... please wait.', 'info');
                        // Simulate progress
                        var currentProgress = parseInt($progressBar.text()) || 0;
                        if (currentProgress < 90) {
                            currentProgress += 1; // Increment slowly
                            $progressBar.css('width', currentProgress + '%').text(currentProgress + '%');
                        }
                    } else if (status === 'completed') {
                        clearInterval(pollingInterval);
                        $progressBar.css('width', '100%').text('100%');
                        addStatusMessage('✓ Audio generated successfully!', 'success');
                        showAudioPreview(response.data.audio_url, response.data.has_transcript, response.data.transcript_url);
                        updateCreditDisplay();
                        resetUI(true);
                    } else if (status === 'failed') {
                        clearInterval(pollingInterval);
                        addStatusMessage('❌ Generation failed: ' + response.data.error, 'error');
                        resetUI(false);
                    }
                } else {
                    // This case handles JSON responses where success is false.
                    addStatusMessage('Polling failed: ' + (response.data.message || 'Unknown error'), 'error');
                }
            },
            error: function(jqXHR, textStatus, errorThrown) {
                // This case handles network errors or non-JSON responses.
                // We don't stop polling here, we just log the error and try again on the next interval.
                addStatusMessage('Polling connection error. Retrying...', 'info');
            }
        });
    }


    // Voice validation logic is handled by inline script validateVoiceSelection().
    // We bind it here to the new elements to ensure consistency if inline script fails.
    var $voiceEls = $('#post2podcast_voice1_kokoro, #post2podcast_voice2_kokoro, #post2podcast_voice1_elevenlabs, #post2podcast_voice2_elevenlabs');
    
    function validateVoiceSelectionLocal() {
        if (typeof window.validateVoiceSelection === 'function') {
            window.validateVoiceSelection();
        }
    }

    $voiceEls.on('change input', validateVoiceSelectionLocal);
    
    // Initial validation check on page load
    validateVoiceSelectionLocal();
    
    function addStatusMessage(message, type) {
        var timestamp = new Date().toLocaleTimeString([], {hour: '2-digit', minute:'2-digit', second:'2-digit'});
        var icon = '';
        
        // Add appropriate icon based on message type
        if (type === 'success') {
            icon = '✓ ';
        } else if (type === 'error') {
            icon = '❌ ';
        } else if (type === 'info') {
            icon = 'ℹ️ ';
        }
        
        var $message = $('<div class="status-message ' + type + '">' +
                       '<span class="timestamp">[' + timestamp + ']</span> ' +
                       '<span class="message">' + icon + message + '</span></div>');
        
        $statusLog.append($message);
        
        // Auto-scroll to bottom
        $statusLog.scrollTop($statusLog[0].scrollHeight);
    }
    
    function resetUI(isSuccess) {
        generationInProgress = false;
        $spinner.removeClass('is-active');
        if (progressInterval) {
            clearInterval(progressInterval);
            progressInterval = null;
        }
        if (timeoutCheckInterval) {
            clearInterval(timeoutCheckInterval);
            timeoutCheckInterval = null;
        }

        if (!isSuccess) { // Only hide progress bar immediately if not a success case
            $progressBarContainer.hide();
            $progressBar.css('width', '0%').text('0%');
        }
        // On success, the bar is at 100%. It will be hidden/reset if user navigates or starts new generation.

        var audioExists = ($('#preview-audio-source').attr('src') && $('#preview-audio-source').attr('src') !== '') ||
                          ($('.post2podcast-existing-audio-player audio source').length > 0 && $('.post2podcast-existing-audio-player audio source').attr('src') !== '') ||
                          ($('.post2podcast-player audio source').length > 0 && $('.post2podcast-player audio source').attr('src') !== '');

        if (audioExists) {
             $('#generate_audio').hide();
             $('#regenerate_audio').show().prop('disabled', false);
             $('#delete_podcast').show().prop('disabled', false);
        } else {
             $('#generate_audio').show().prop('disabled', false);
             $('#regenerate_audio').hide();
             $('#delete_podcast').hide();
        }

        if (eventSource) {
            eventSource.close();
            eventSource = null;
        }
    }
    
    function showAudioPreview(audioUrl, hasTranscript, transcriptUrl) {
        // Update the audio source
        var $audioSource = $('#preview-audio-source');
        $audioSource.attr('src', audioUrl);
        
        // Update the download link
        $('#download-preview-audio').attr('href', audioUrl);

        // Update the transcript download link
        if (hasTranscript !== false) {
            var url = transcriptUrl;
            if (!url) {
                var postId = $('#post_ID').val() || $('input[name="post_ID"]').val() || (typeof post2podcast !== 'undefined' ? post2podcast.post_id : null);
                if (postId) {
                    url = getAjaxUrl() + '?action=post2podcast_download_transcript&post_id=' + postId;
                }
            }
            if (url) {
                $('#download-preview-transcript').attr('href', url);
                $('#download-preview-transcript-wrapper').show();
            }
        }
        
        // Load the new audio source
        var audioPlayer = $audioSource[0];
        var audio = audioPlayer.parentElement;
        
        // When metadata is loaded, show the duration
        audioPlayer.onloadedmetadata = function() {
            var duration = formatDuration(audio.duration);
            $('#audio-duration').text(duration);
        };
        
        // Show the audio preview container
        $('#audio-preview-container').show();
        
        // Force the audio to load
        audio.load();
    }
    
    function formatDuration(seconds) {
        var minutes = Math.floor(seconds / 60);
        var remainingSeconds = Math.floor(seconds % 60);
        return minutes + ':' + (remainingSeconds < 10 ? '0' : '') + remainingSeconds;
    }
    
    function updateCreditDisplay() {
        // Update the credit display in the metabox after successful generation
        var $creditsInfo = $('#post2podcast-credits-info-metabox');
        if ($creditsInfo.length > 0) {
            // Make an AJAX call to get updated credit information
            $.ajax({
                url: getAjaxUrl(),
                type: 'POST',
                data: {
                    action: 'post2podcast_get_credit_info',
                    nonce: post2podcast.nonce
                },
                success: function(response) {
                    if (response.success && response.data.html) {
                        $creditsInfo.html(response.data.html);
                        addStatusMessage('Credit display updated', 'info');
                    }
                },
                error: function() {
                    // Silently fail - credit display update is not critical
                    console.log('Failed to update credit display');
                }
            });
        }
    }
    
    // Clean up event source when leaving the page
    $(window).on('beforeunload', function() {
        if (eventSource) {
            eventSource.close();
        }
        if (timeoutCheckInterval) {
            clearInterval(timeoutCheckInterval);
        }
    });
    
    // Handle download preview audio
    $('#download-preview-audio').on('click', function(e) {
        e.preventDefault();
        var audioUrl = $('#preview-audio source').attr('src');
        if (audioUrl) {
            var a = document.createElement('a');
            a.href = audioUrl;
            a.download = 'preview-audio.mp3';
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
        }
    });
    
    // Handle page unload to prevent leaving during generation
    $(window).on('beforeunload', function() {
        if (generationInProgress) {
            return 'Audio generation is in progress. Are you sure you want to leave?';
        }
    });

    // Handle ElevenLabs toggle in settings and meta box
    $('#elevenlabs_enabled').on('change', function() {
        var isEnabled = $(this).is(':checked');
        
        // Toggle the API key field
        $('.elevenlabs-dependent-field').toggle(isEnabled);
        $('#elevenlabs_api_key').prop('disabled', !isEnabled);
        
        // Toggle voice fields
        if (isEnabled) {
            $('.elevenlabs-voice-fields').show();
            $('.elevenlabs-voice-fields input').prop('disabled', false);
            
            $('.kokoro-voice-fields').hide();
            $('.kokoro-voice-fields select').prop('disabled', true);
        } else {
            $('.elevenlabs-voice-fields').hide();
            $('.elevenlabs-voice-fields input').prop('disabled', true);
            
            $('.kokoro-voice-fields').show();
            $('.kokoro-voice-fields select').prop('disabled', false);
        }
    });
});

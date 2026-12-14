/**
 * Post2Podcast Analytics Tracker
 * Privacy-friendly, lightweight listener engagement tracker for embedded podcast players.
 * Supports both WaveformPlayer custom events and native HTML5 <audio> media elements.
 */
(function () {
    'use strict';

    if (typeof window.post2podcast_analytics === 'undefined') {
        return;
    }

    var config = window.post2podcast_analytics;
    var ajaxUrl = config.ajax_url;
    var nonce = config.nonce;

    // Get or create anonymous session token (stored only in sessionStorage, cleared when browser closes)
    function getSessionId() {
        var storageKey = 'p2p_listener_session_id';
        try {
            var sess = sessionStorage.getItem(storageKey);
            if (!sess) {
                sess = 'p2p_' + Math.random().toString(36).substring(2, 15) + '_' + Date.now().toString(36);
                sessionStorage.setItem(storageKey, sess);
            }
            return sess;
        } catch (e) {
            return 'p2p_anon_' + Date.now().toString(36);
        }
    }

    var sessionId = getSessionId();

    // Store active player session states keyed by postId
    var activeSessions = {};

    function getOrCreateSession(postId, wrapper) {
        postId = parseInt(postId, 10);
        if (!postId) return null;

        if (!activeSessions[postId]) {
            activeSessions[postId] = {
                postId: postId,
                wrapper: wrapper || null,
                isPlaying: false,
                hasStarted: false,
                listenedSeconds: 0,
                lastTickTime: null,
                currentTime: 0,
                totalDuration: 0,
                maxPosition: 0,
                heartbeatTimer: null
            };
        } else if (wrapper && !activeSessions[postId].wrapper) {
            activeSessions[postId].wrapper = wrapper;
        }
        return activeSessions[postId];
    }

    function sendTrackingPayload(payload, useBeacon) {
        payload.action = 'post2podcast_track_event';
        payload.nonce = nonce;
        payload.session_id = sessionId;

        if (useBeacon && navigator.sendBeacon) {
            try {
                var formData = new FormData();
                for (var key in payload) {
                    if (payload.hasOwnProperty(key)) {
                        formData.append(key, payload[key]);
                    }
                }
                var sent = navigator.sendBeacon(ajaxUrl, formData);
                if (sent) return;
            } catch (e) {
                // Fallback to fetch
            }
        }

        // Fetch with keepalive
        try {
            var urlParams = new URLSearchParams();
            for (var k in payload) {
                if (payload.hasOwnProperty(k)) {
                    urlParams.append(k, payload[k]);
                }
            }

            fetch(ajaxUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
                },
                body: urlParams.toString(),
                keepalive: true
            }).catch(function () {});
        } catch (err) {
            // Fallback for older browsers
            try {
                var xhr = new XMLHttpRequest();
                xhr.open('POST', ajaxUrl, true);
                xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded; charset=UTF-8');
                xhr.send(urlParams ? urlParams.toString() : '');
            } catch (xhrErr) {}
        }
    }

    function tickListenedTime(state) {
        if (!state || !state.isPlaying || !state.lastTickTime) return;
        var now = Date.now();
        var elapsedSec = (now - state.lastTickTime) / 1000;
        state.lastTickTime = now;

        // Cap elapsed increment to max 15s to handle background tab sleep anomalies
        if (elapsedSec > 0 && elapsedSec < 15) {
            state.listenedSeconds += elapsedSec;
        }
    }

    function handlePlay(postId, duration, currentTime, wrapper) {
        var state = getOrCreateSession(postId, wrapper);
        if (!state) return;

        if (duration && !isNaN(duration) && isFinite(duration) && duration > 0) {
            state.totalDuration = Math.round(duration);
        }
        if (currentTime && !isNaN(currentTime) && isFinite(currentTime)) {
            state.currentTime = Math.round(currentTime);
        }

        state.isPlaying = true;
        state.lastTickTime = Date.now();

        if (!state.hasStarted) {
            state.hasStarted = true;
            sendTrackingPayload({
                event_type: 'play',
                post_id: state.postId,
                total_duration: state.totalDuration,
                current_time: state.currentTime,
                listened_seconds: Math.round(state.listenedSeconds)
            }, false);
        }

        // Start heartbeat interval (every 10 seconds)
        if (!state.heartbeatTimer) {
            state.heartbeatTimer = setInterval(function () {
                if (state.isPlaying) {
                    tickListenedTime(state);
                    sendTrackingPayload({
                        event_type: 'progress',
                        post_id: state.postId,
                        total_duration: state.totalDuration,
                        current_time: state.currentTime,
                        listened_seconds: Math.round(state.listenedSeconds)
                    }, false);
                }
            }, 10000);
        }
    }

    function handlePause(postId, duration, currentTime) {
        var state = getOrCreateSession(postId);
        if (!state) return;

        if (state.isPlaying) {
            tickListenedTime(state);
            state.isPlaying = false;
        }

        if (currentTime && !isNaN(currentTime) && isFinite(currentTime)) {
            state.currentTime = Math.round(currentTime);
        }
        if (duration && !isNaN(duration) && isFinite(duration) && duration > 0) {
            state.totalDuration = Math.round(duration);
        }

        sendTrackingPayload({
            event_type: 'progress',
            post_id: state.postId,
            total_duration: state.totalDuration,
            current_time: state.currentTime,
            listened_seconds: Math.round(state.listenedSeconds)
        }, false);
    }

    function handleTimeUpdate(postId, currentTime, duration) {
        var state = getOrCreateSession(postId);
        if (!state) return;

        if (currentTime && !isNaN(currentTime) && isFinite(currentTime)) {
            state.currentTime = Math.round(currentTime);
            if (state.currentTime > state.maxPosition) {
                state.maxPosition = state.currentTime;
            }
        }
        if (duration && !isNaN(duration) && isFinite(duration) && duration > 0) {
            state.totalDuration = Math.round(duration);
        }
    }

    function handleEnded(postId, duration) {
        var state = getOrCreateSession(postId);
        if (!state) return;

        tickListenedTime(state);
        state.isPlaying = false;
        if (state.heartbeatTimer) {
            clearInterval(state.heartbeatTimer);
            state.heartbeatTimer = null;
        }

        var finalDuration = (duration && isFinite(duration) && duration > 0) ? Math.round(duration) : state.totalDuration;

        sendTrackingPayload({
            event_type: 'progress',
            post_id: state.postId,
            total_duration: finalDuration,
            current_time: finalDuration,
            listened_seconds: Math.round(state.listenedSeconds),
            completed: 1
        }, false);
    }

    function getPostIdFromElement(el) {
        if (!el) return 0;
        var wrapper = el.closest ? el.closest('.post2podcast-player-wrapper') : null;
        if (wrapper) {
            var id = wrapper.getAttribute('data-post-id') || (wrapper.dataset ? wrapper.dataset.postId : null);
            if (id) return parseInt(id, 10);
        }
        // Traverse DOM upwards as fallback
        var current = el;
        while (current && current !== document.body) {
            if (current.getAttribute && current.getAttribute('data-post-id')) {
                return parseInt(current.getAttribute('data-post-id'), 10);
            }
            current = current.parentElement;
        }
        return 0;
    }

    // 1. LISTEN TO WAVEFORMPLAYER CUSTOM DOM EVENTS (Bubbles up through wrapper and document)
    document.addEventListener('waveformplayer:play', function (e) {
        var postId = getPostIdFromElement(e.target);
        var player = e.detail && e.detail.player;
        var dur = player && player.audio ? player.audio.duration : (player && typeof player.getSeekDuration === 'function' ? player.getSeekDuration() : 0);
        var cur = player && player.audio ? player.audio.currentTime : (player && typeof player.getSeekCurrentTime === 'function' ? player.getSeekCurrentTime() : 0);
        var wrapper = e.target && e.target.closest ? e.target.closest('.post2podcast-player-wrapper') : null;
        if (postId) {
            handlePlay(postId, dur, cur, wrapper);
        }
    });

    document.addEventListener('waveformplayer:pause', function (e) {
        var postId = getPostIdFromElement(e.target);
        var player = e.detail && e.detail.player;
        var dur = player && player.audio ? player.audio.duration : (player && typeof player.getSeekDuration === 'function' ? player.getSeekDuration() : 0);
        var cur = player && player.audio ? player.audio.currentTime : (player && typeof player.getSeekCurrentTime === 'function' ? player.getSeekCurrentTime() : 0);
        if (postId) {
            handlePause(postId, dur, cur);
        }
    });

    document.addEventListener('waveformplayer:timeupdate', function (e) {
        var postId = getPostIdFromElement(e.target);
        var cur = e.detail ? e.detail.currentTime : 0;
        var dur = e.detail ? e.detail.duration : 0;
        if (postId) {
            handleTimeUpdate(postId, cur, dur);
        }
    });

    document.addEventListener('waveformplayer:ended', function (e) {
        var postId = getPostIdFromElement(e.target);
        var dur = e.detail ? e.detail.duration : 0;
        if (postId) {
            handleEnded(postId, dur);
        }
    });

    // 2. LISTEN TO NATIVE HTML5 <audio> EVENTS (Capture Phase)
    document.addEventListener('play', function (e) {
        if (e.target && e.target.tagName === 'AUDIO') {
            var postId = getPostIdFromElement(e.target);
            var wrapper = e.target.closest ? e.target.closest('.post2podcast-player-wrapper') : null;
            if (postId) {
                handlePlay(postId, e.target.duration, e.target.currentTime, wrapper);
            }
        }
    }, true);

    document.addEventListener('pause', function (e) {
        if (e.target && e.target.tagName === 'AUDIO') {
            var postId = getPostIdFromElement(e.target);
            if (postId) {
                handlePause(postId, e.target.duration, e.target.currentTime);
            }
        }
    }, true);

    document.addEventListener('timeupdate', function (e) {
        if (e.target && e.target.tagName === 'AUDIO') {
            var postId = getPostIdFromElement(e.target);
            if (postId) {
                handleTimeUpdate(postId, e.target.currentTime, e.target.duration);
            }
        }
    }, true);

    document.addEventListener('ended', function (e) {
        if (e.target && e.target.tagName === 'AUDIO') {
            var postId = getPostIdFromElement(e.target);
            if (postId) {
                handleEnded(postId, e.target.duration);
            }
        }
    }, true);

    // 3. FLUSH SESSIONS ON TAB HIDE, UNLOAD, OR NAVIGATION
    function flushAllSessions(useBeacon) {
        for (var pid in activeSessions) {
            if (activeSessions.hasOwnProperty(pid)) {
                var state = activeSessions[pid];
                if (state.hasStarted) {
                    if (state.isPlaying) {
                        tickListenedTime(state);
                    }
                    var isComplete = (state.totalDuration > 0 && state.currentTime >= (state.totalDuration * 0.95)) ? 1 : 0;
                    sendTrackingPayload({
                        event_type: 'progress',
                        post_id: state.postId,
                        total_duration: state.totalDuration,
                        current_time: state.currentTime,
                        listened_seconds: Math.round(state.listenedSeconds),
                        completed: isComplete
                    }, useBeacon);
                }
            }
        }
    }

    window.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'hidden') {
            flushAllSessions(true);
        }
    });

    window.addEventListener('pagehide', function () {
        flushAllSessions(true);
    });

    window.addEventListener('beforeunload', function () {
        flushAllSessions(true);
    });

    // 4. TRANSCRIPT DOWNLOAD TRACKING
    document.addEventListener('click', function (e) {
        var target = e.target && e.target.closest ? e.target.closest('a') : null;
        if (!target) return;

        var href = target.getAttribute('href') || '';
        if (href.indexOf('post2podcast_download_transcript') !== -1 || target.hasAttribute('data-p2p-transcript-download')) {
            var postId = getPostIdFromElement(target);
            if (!postId) {
                var match = href.match(/post_id=(\d+)/);
                if (match) {
                    postId = parseInt(match[1], 10);
                }
            }

            if (postId) {
                sendTrackingPayload({
                    event_type: 'transcript',
                    post_id: postId,
                    total_duration: 0,
                    current_time: 0,
                    listened_seconds: 0
                }, false);
            }
        }
    });
})();

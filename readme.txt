=== Post2Podcast – AI Podcast Generator & Text to Speech ===
Contributors: samukbg
Tags: text to speech, podcast, tts, read aloud, audio player
Requires at least: 5.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.6.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

AI podcast generator and text to speech for WordPress: each post becomes a two-host podcast episode, with a player and a feed for Spotify and Apple.

== Description ==

Post2Podcast turns your WordPress posts into podcast episodes. Instead of a single text-to-speech (TTS) voice reading the article aloud, it writes a short conversation between two hosts about your post, voices it with natural AI voices, and puts an audio player at the top of the post.

Your readers get a "listen to this article" option. You get a podcast made from content you already wrote, on your own site and, if you want, on Spotify and Apple Podcasts. No API key and no recording gear.

Watch the 50-second demo:

https://www.youtube.com/watch?v=MHLGttN3Cw4

= How it works =

1. Install and activate. A short welcome guide lists your latest posts.
2. Click "Create episode" next to a post. The episode is written and voiced, usually in one to two minutes, and the MP3 is saved on your own site.
3. The player appears in the post. Turn on automatic episodes and every new post gets one by itself.

= Your blog on Spotify and Apple Podcasts =

Post2Podcast publishes a podcast feed (RSS) of your episodes, with cover art, categories and episode lengths. Submit the feed once to Apple Podcasts and Spotify, and new episodes show up there on their own. Episodes are clearly labelled as voiced by AI, as Apple asks.

= Features =

* **Two-host conversations**: a host and a co-host discuss your article, which is easier to listen to than a narration of the full text.
* **Natural AI voices**: choose the voice of each speaker, preview voices in the editor, and describe the tone you want ("friendly and curious", "calm and analytical").
* **19+ languages**: the language of the post is detected, and the episode is written and voiced in that language (English, Spanish, Portuguese, French, German, Italian, Dutch, Japanese, Chinese, Arabic, Hindi and more).
* **Podcast feed for Spotify and Apple Podcasts**: one feed URL, step-by-step instructions in the settings.
* **Waveform audio player**: matches light and dark themes, with 1.5x and 2x playback speed and an optional MP3 download button.
* **Automatic episodes**: every newly published post can get its episode without you doing anything.
* **Bulk generation**: turn your existing posts into episodes in one go.
* **Transcripts**: download the transcript of every episode, or show it under the player.
* **Search-friendly**: each episode is described with structured data (schema.org) on its post.
* **Podcast analytics**: plays, unique listeners, listen time, completion rate, a retention funnel, devices, and a per-episode table with CSV export. No third-party cookies.
* **Version history**: restore a previous audio version, or delete an episode's audio from the editor.
* **Posts and Pages**: enable audio for Pages too.
* **Your files stay with you**: MP3 files live in your WordPress uploads folder and keep working if you stop using the service.

= Who it is for =

* Bloggers, coaches and consultants who want a podcast without recording one
* Content marketing teams that want an audio channel from the blog they already publish
* Newsletter writers and educators turning articles and lessons into audio
* Agencies adding audio to client sites

= Free and PRO =

**Free**: 10 episodes with every feature: all voices and languages, the player, automatic and bulk generation, analytics and the podcast feed. No card needed.

**PRO, $19.90 per month**: 300 episodes a month, ElevenLabs voices with your own ElevenLabs key, and priority support. Cancel any time; your episodes stay on your site.

More details: [post2podcast.xyz](https://post2podcast.xyz/)

= External services =

To create an episode, the plugin sends the text of the post, your voice settings and your site address to the Post2Podcast service (https://post2podcast.fly.dev), which writes the script and produces the audio with AI models, then returns the MP3 to your site. This happens only when you generate an episode (or when automatic generation is on). The service keeps your site's credit and subscription status, and keeps each generation job (the generated script and audio file) for a limited time so your site can collect the result. Privacy details: https://post2podcast.xyz/privacy/

The admin analytics page loads Chart.js from the jsDelivr CDN, and the player loads its waveform script from unpkg.com.

== Installation ==

1. In your WordPress admin, go to Plugins → Add New, search for "Post2Podcast", then install and activate it.
2. Click "Finish setup" in the notice (or open Post-to-Podcast → Get started) and create your first episode from one of your recent posts.
3. Optional: turn on automatic episodes, and submit your podcast feed to Spotify and Apple Podcasts from the settings.

== Frequently Asked Questions ==

= Is it free? =

Yes, for the first 10 episodes, with every feature. After that, PRO is $19.90 a month for 300 episodes.

= How is this different from a text-to-speech or read-aloud plugin? =

Most audio plugins read the post word for word in one voice. Post2Podcast rewrites the post as a conversation between two hosts, which is easier to listen to for tutorials, news and long reads. If you need an exact narration of every sentence, a read-aloud plugin is the better fit.

= Can I publish the episodes on Spotify and Apple Podcasts? =

Yes. The plugin creates a podcast feed of your episodes. Add a square cover image in the settings, copy the feed URL, and submit it once in Apple Podcasts Connect and Spotify for Creators. New episodes are picked up automatically.

= Do I need an API key or an application password? =

No. The service writes and voices the episode and sends the MP3 back to your site. ElevenLabs voices are optional and use your own ElevenLabs key.

= How long does an episode take to generate? =

Usually between 30 seconds and 2 minutes. Very long posts can take up to 5 minutes.

= Which languages are supported? =

English, Portuguese, Spanish, French, German, Italian, Dutch, Russian, Japanese, Chinese, Arabic, Hindi, Korean, Turkish, Polish, Swedish, Danish, Norwegian and Finnish. The language is detected from the post.

= Where are the audio files stored? =

In your WordPress uploads folder, as MP3. They are part of your normal site backups.

= What happens to my episodes if I cancel PRO? =

Nothing. The files stay on your server, and the players and the podcast feed keep working. You only need credits to create new episodes.

= Can I edit the audio? =

Not directly. Change the voices or the speaking instructions and regenerate; the previous version stays in the version history.

= Can I delete an episode? =

Yes. Use Delete Audio under the player in the post editor, or next to the post in Post-to-Podcast → Settings.

= Does it work with Pages? =

Yes. Turn on "Pages-to-Podcast" in the settings.

= Is the analytics tracking GDPR friendly? =

Listening stats use anonymous session tokens and salted IP hashes, with no third-party cookies. You can turn tracking off in the settings.

= Generation failed. What should I check? =

1. You still have credits (shown in the Podcast Settings box).
2. The post has text content.
3. Your site can make outgoing HTTPS requests (some hosts block them).
If it still fails, open a support topic with your WordPress version and I'll look into it.

= The player is not showing. What should I check? =

Clear your caching plugin first. Then check that the post has generated audio (the editor box shows a player) and that no other audio plugin is replacing the content.

== Screenshots ==

1. The audio player on a published post: waveform, playback speed and episode length.
2. Podcast Settings in the post editor: detected language, a voice and speaking style for each of the two hosts, and the generated audio with its transcript.
3. Podcast Analytics: plays, listeners, listen time, completion rate, retention funnel and listener devices.
4. Bulk generation: pick the voices once, select the posts and generate episodes for all of them.
5. Free and PRO plans with the number of episodes you have left.

== Changelog ==

= 1.6.0 =
* New: a podcast feed, so you can publish your episodes on Spotify, Apple Podcasts and other podcast apps.
* New: a welcome guide to create your first episode in a few clicks.
* New: optional transcript under the player, and search-engine friendly episode details.
* Improved: no setup needed before your first episode.
* Improved: clearer view of your free episodes and plan.
* Fixes and stability improvements.

= 1.5.6 =
* FEATURE: Added option to delete generated audio files directly from the post editor and settings.
* ENHANCEMENT: Clean up audio files and associated data when removing podcast episodes from posts.

= 1.5.5 =
* FIX: Resolved intermittent "fail" messages when generating a podcast from the editor or the Bulk Generation panel.
* FIX: Automatic generation for newly published posts now triggers reliably on sites with multiple authors or administrators.
* FIX: Preserve the Bulk Generation and Auto-Generation toggles across settings page reloads so they are no longer flipped off unexpectedly.
* ENHANCEMENT: Clearer error message when a subscription cannot be matched, with an automatic account re-sync.
* ENHANCEMENT: Captioned images and pullquote blocks are no longer dropped from the generated podcast script.

= 1.5.4 =
* FIX: Resolved podcast generation failure caused by third-party shortcodes (such as Section Separator Block) and Gutenberg block comments in post content.
* ENHANCEMENT: Added robust pre-processing sanitization for shortcodes, SVG markup, and block syntax before script generation.
* ENHANCEMENT: Hardened AI dialogue and TTS synthesis pipeline to strip stage directions and bracketed markers, preventing zero-byte audio generation errors.

= 1.5.3 =
* FIX: Resolved visitor playback analytics not tracking on WaveformPlayer by listening to native custom bubbling DOM events and audio capture handlers.
* ENHANCEMENT: Improved playback heartbeat reporting and background tab exit session synchronization.

= 1.5.2 =
* FEATURE: Added pagination for the Episode Performance table (max 20 items per page) with Previous/Next controls and live search recalculation.
* PERFORMANCE: Optimized table rendering and memory usage for blogs with large episode catalogs.

= 1.5.1 =
* ENHANCEMENT: List all existing generated podcast episodes in the analytics performance table.
* FEATURE: Added baseline statistics generator tool for podcasts created prior to v1.5.0.
* UI: Added "No plays yet" status badge for newly indexed episodes awaiting visitor playback.

= 1.5.0 =
* FEATURE: Added comprehensive Podcast Analytics dashboard as a new sub-menu item in Post-to-Podcast.
* FEATURE: In-depth tracking of total plays, unique listeners, cumulative listen time, average listen duration, and completion rates.
* FEATURE: Interactive audience retention funnel tracking drop-off across Started, 25%, 50%, 75%, and 100% completion milestones.
* FEATURE: Visual daily listening trends chart and listener device breakdown (Desktop, Mobile, Tablet).
* FEATURE: Detailed per-episode performance table with instant search and one-click CSV export.
* PRIVACY: Privacy-friendly, GDPR/ePrivacy compliant tracking using anonymous session tokens and salted IP hashes without third-party cookies.
* SETTINGS: Added toggle in plugin settings to easily enable or disable analytics tracking.

= 1.4.8 =
* FEATURE: Added instant "Download Transcript" link to the real-time audio preview box immediately upon generation completion.
* ENHANCEMENT: Made transcript available directly on post draft and edit screens without requiring a page refresh.

= 1.4.7 =
* FIX: Enabled audio generation directly from edit screens on draft and unpublished posts without requiring prior publishing.
* FIX: Resolved persistence issue where ElevenLabs and Auto-Generation toggles reverted after saving or refreshing the settings page.
* FIX: Added instant visual save confirmation banner and responsive Save button behavior on the settings page.
* FIX: Expanded Kokoro voice validation and mapping to ensure selected voices (including British Lily and all regional voices) are correctly processed without falling back to defaults.

= 1.4.6 =
* COMPATIBILITY: Tested and verified full compatibility with WordPress 7.1.
* COMPATIBILITY: Enhanced post editor metabox JavaScript to seamlessly handle WordPress 7.1 iframed editor context.
* COMPATIBILITY: Hardened AJAX fallback resolution and nonce verification across block and classic editor modes.

= 1.4.5 =
* FIX: Ensured PRO monthly credits reset to 300 upon monthly billing period rollover.
* FIX: Separated PRO monthly credit deduction from FREE lifetime credit usage.

= 1.4.4 =
* FIX: Enhanced PRO subscription auto-synchronization and instant tier activation upon checkout.
* FIX: Improved resilience for WordPress sites behind Cloudflare.

= 1.4.3 =
* FEATURE: Added local instant preview audio files for British English voices.

= 1.4.2 =
* TWEAK: Replaced the emoji play button icon with a minimalistic Dashicons play icon.

= 1.4.1 =
* FIX: Voice preview buttons now play instantly via local audio files instead of making server requests, resolving generation timeouts.

= 1.4.0 =
* FEATURE: Added ability to download generated transcripts for your podcasts.
* FEATURE: Added "Play" buttons to preview Kokoro voices directly inside the post editor.
* FEATURE: Added Version History so you can seamlessly restore previous audio generations!
* FIX: Hardened AI system prompt to prevent hallucinating fake quotes attributed to real people.
* TWEAK: Simplified voice labels to make selecting voices easier.

= 1.3.41 =
* DOCS: Updated pricing information in the readme files.

= 1.3.40 =
* FIX: Automatic generation now skips posts that already have audio, preventing unwanted regeneration on edits.
* FIX: Clarified setup instructions to highlight OpenAI as the quick start path.
* FIX: Added tone and style descriptors to voices in the dropdown to aid selection.
* FIX: Improved speaker instructions placeholders to demonstrate conversational prompting.
* FIX: Added a warning that regenerating audio will replace the existing file.

= 1.3.39 =
* ENHANCEMENT: Added 1.5x playback speed option to the audio player toggle button.

= 1.3.38 =
* ENHANCEMENT: Moved RSS2Post promotional banner to the top of the settings page.

= 1.3.37 =
* ENHANCEMENT: Added RSS2Post promotion to the settings page.

= 1.3.36 =
* FIXED: Removed vertical margin from the player wrapper to prevent CSS conflicts with certain WordPress themes.

= 1.3.35 =
* FIXED: Ensured the frontend audio player is properly injected into pages when the "Pages-to-Podcast" feature is enabled.

= 1.3.34 =
* ENHANCEMENT: Added a validation check to prevent podcast generation if a post or page has no text content.

= 1.3.33 =
* FIXED: Resolved an issue where the "Enable MP3 Download Button" and "Enable Pages-to-Podcast" checkboxes would not save correctly on the settings page.

= 1.3.32 =
* FIXED: Resolved a JavaScript error that prevented plugin settings from saving.

= 1.3.31 =
* ENHANCEMENT: Added a new setting "Pages-to-Podcast" to allow generating audio and embedding the player within WordPress Pages, and fixed background processing for pages.

= 1.3.30 =
* ENHANCEMENT: Integrated all new Kokoro voices to expand available languages and speech profiles.
* FIXED: ElevenLabs dynamic UI toggle is now instant without requiring a page refresh.

= 1.3.29 =
* FIXED: Made the audio player background transparent and set texts to dynamically inherit the website's theme colors to ensure perfect visibility across all setups.

= 1.3.28 =
* FIXED: Corrected vertical alignment of the SVG icons inside the new audio player controls.

= 1.3.27 =
* ENHANCEMENT: Refactored audio player CSS to fully support modern Dark and Light mode themes natively.

= 1.3.26 =
* ENHANCEMENT: Made the "Download MP3" button an optional setting inside the plugin configuration page. By default, it is now disabled.

= 1.3.25 =
* ENHANCEMENT: Added 2x playback speed toggle and direct MP3 download button to the new Waveform player.

= 1.3.24 =
* ENHANCEMENT: Replaced standard HTML5 audio player with an interactive Waveform player.

= 1.3.23 =
* FIXED: Database-whitelisted domains now correctly display Self-Hosted configuration options inside the plugin.

= 1.3.22 =
* FIXED: Ensured that new posts correctly inherit the default voice and speaker settings from the plugin options instead of falling back to hardcoded defaults.

= 1.3.21 =
* FIXED: ElevenLabs Voice IDs and other custom voice settings are now correctly saved and persisted within the plugin settings page (Bulk Generation UI).

= 1.3.20 =
* FIXED: ElevenLabs Voice IDs are now correctly passed and respected even if the post hasn't been saved yet.
* FIXED: Resolved a 504 Gateway Timeout error by optimizing server-side audio generation processing.

= 1.3.19 =
* FIXED: Ensured that Kokoro and ElevenLabs voice settings are preserved separately, preventing accidental overwriting when switching TTS models.

= 1.3.18 =
* FIXED: Ensured whitelisted domains using "www." are correctly detected and mapped.

= 1.3.17 =
* NEW: Added toggle switch for ElevenLabs integration.
* NEW: Post editor now accepts ElevenLabs Voice IDs dynamically when ElevenLabs is enabled.
* NEW: Implemented auto-save in the plugin settings page.
* FIXED: Resolved an issue where the ElevenLabs API Key was not saving.

= 1.3.16 =
* FIXED: Resolved an issue where saving settings caused whitelisted websites to drop out of self-hosted tier.
* FIXED: Removed "(PRO / Self-Hosted)" from the ElevenLabs settings title.

= 1.3.15 =
* FIXED: Made ElevenLabs TTS integration also available for Self-Hosted users.

= 1.3.14 =
* NEW: Added ElevenLabs TTS integration for PRO users to generate higher quality podcast audio.

= 1.3.13 =
* FIXED: Optimized backend audio storage and added automatic storage recovery for generated podcast episodes.

= 1.3.10 =
* FIXED: Resolved an issue where non-whitelisted sites incorrectly showed a self-hosted warning message during Stripe checkout.

= 1.3.9 =
* FIXED: Resolved an issue where bulk generation status was not updating correctly due to local metadata polling. It now correctly polls the remote server.

= 1.3.8 =
* FIXED: A PHP parse error that was causing the plugin to crash.

= 1.3.7 =
* FIXED: A bug that caused the "Completed job is missing audio data" error.
* FIXED: A bug that caused 404 errors for the job status endpoint.
* IMPROVED: The text sent to the TTS server is now cleaned to prevent special characters from being spelled out.
* CLEANUP: Removed a significant amount of unused and dead code from both the plugin and the server project.
* REFACTOR: Refactored the bulk generation and auto-generation features to use a more robust asynchronous polling mechanism.

= 1.3.5 =
* FIXED: Removed unused and dead code from admin.js for better performance and maintainability.

= 1.3.4 =
* FIXED: Resolved timeout issues for very long articles by implementing intelligent adaptive summarization.
* IMPROVED: Articles over 5,000 words now use more aggressive summarization to prevent generation timeouts.
* IMPROVED: Very long articles (10,000+ words) are automatically optimized for faster processing without losing key content.
* ADDED: New job status endpoint for better progress tracking without connection timeouts.
* IMPROVED: Enhanced connection stability and reduced generation time for long-form content.

= 1.3.3 =
* FIXED: Resolved parameter mismatch error in WordPress article to audio generation during text summarization process.
* IMPROVED: Enhanced text processing pipeline for better audio generation quality.
* IMPROVED: Optimized AI model integration for faster and more reliable podcast generation.

= 1.3.2 =
* FIXED: Improved text summarization process to resolve API parameter errors.
* IMPROVED: Enhanced AI processing pipeline for better podcast quality.

= 1.3.1 =
* IMPROVED: Summarization word count is now dynamically controlled by the 'max_words' parameter for more precise summaries.

= 1.3.0 =
* MAJOR UPDATE: Streaming SSE architecture for long audio generation without timeouts
* FIXED: Language detection now correctly auto-selects voices from the SAME detected language
* FIXED: French language now uses the same voice (ff_siwis) for both speakers since only one French voice is available
* ADDED: New backend SSE endpoint (/generate-with-progress) that streams real-time progress updates
* IMPROVED: WordPress plugin now receives continuous progress updates during generation via cURL streaming
* IMPROVED: Enhanced voice auto-selection with better logging and user feedback
* IMPROVED: Frontend JavaScript validates voice selection and triggers change event after auto-selection
* IMPROVED: Frontend timeout extended to 25 minutes to accommodate very long article generation
* IMPROVED: Better error messages when suggested voices are not found in dropdowns
* IMPROVED: Better handling of long-running audio generation (15-20+ minutes for lengthy articles)

= 1.2.9 =
* CRITICAL FIX: SSE connection timeout after 2 minutes during long audio generation - now uses streaming backend endpoint
* ADDED: New backend SSE endpoint (/generate-with-progress) that streams real-time progress updates
* IMPROVED: WordPress plugin now receives continuous progress updates during generation, preventing connection timeouts
* IMPROVED: Frontend timeout extended to 25 minutes to accommodate very long article generation
* IMPROVED: Better handling of long-running audio generation (15-20+ minutes for lengthy articles)
* TECHNICAL: Switched from blocking HTTP requests to SSE streaming with cURL for continuous progress updates

= 1.2.8 =
* CRITICAL FIX: Corrupted MP3 files with long articles - audio now generates completely without truncation
* FIXED: HTTP timeout issues on backend server (increased to 30 minutes for long audio generation)
* FIXED: PHP memory and execution time limits automatically increased to handle large audio files
* IMPROVED: Comprehensive audio validation - validates base64 encoding, decoded content size, and file integrity
* IMPROVED: Enhanced logging with timing, response sizes, and detailed error diagnostics
* IMPROVED: Backend server timeouts extended to 30 minutes for long-running audio generation
* IMPROVED: Automatic memory increase to 512MB for processing large audio files
* IMPROVED: Better JSON decode error handling to detect truncated responses

= 1.2.7 =
* FIXED: Error handling now properly detects and reports server failures instead of showing 100% progress
* FIXED: Language detection now automatically selects appropriate Kokoro TTS voices in dropdown menus
* IMPROVED: Automatic server fallback - when one TTS server fails, automatically tries the next available server
* IMPROVED: Added 3-minute timeout detection to catch when server stops responding during generation
* IMPROVED: Better error messages showing specific failure reasons (connection errors, server errors, timeouts)
* IMPROVED: Progress bar now correctly stops on errors instead of completing to 100%
* ENHANCED: Backend now uses Kokoro TTS voice codes for all language-specific voice recommendations

= 1.2.6 =
* IMPROVED: Minor bug fixes and performance improvements.

= 1.2.4 =
* IMPROVED: Minor bug fixes and performance improvements.

= 1.2.3 =
* IMPROVED: Minor bug fixes and performance improvements.

= 1.2.2 =
* FIXED: A bug causing "404 Not Found" errors by reverting a faulty timeout fix.
* IMPROVED: Enhanced multi-language text generation capabilities.
* IMPROVED: Streamlined configuration interface for better user experience.
* CLEANUP: Removed unused code for better performance.

= 1.2.1 =
* FIXED: Connection timeout during audio generation for long posts by enforcing the asynchronous, polling-based generation method.

= 1.2.0 =
* FIXED: Critical bugs preventing audio generation due to server communication errors (502, 400).
* FIXED: Whitelist was not being correctly applied, causing credit deduction for whitelisted sites.
* FIXED: Audio file decoding error caused by incorrect format handling (MP3 instead of WAV).
* IMPROVED: Server fallback logic is now more robust, properly cycling through all servers on failure.
* IMPROVED: Initial server selection is now randomized to distribute load.

= 1.1.9 =
* ADDED: Promotional banner for RSS-To-Post Generator plugin
* IMPROVED: Cross-promotion of complementary automation tools
* ENHANCED: User interface with modern design elements

= 1.1.8 =
* FIXED: Tier activation logic for improved subscription handling
* FIXED: Automatic and bulk generation feature availability
* IMPROVED: Credit checking system for better user experience

= 1.1.7 =
* FIXED: Configuration detection in settings page
* IMPROVED: Subscription status accuracy in settings display

= 1.1.6 =
* IMPROVED: Enhanced subscription tier display in settings page
* IMPROVED: Better visual organization of subscription options

= 1.1.5 =
* REMOVED: Lifetime subscription option (now only Free and PRO tiers available)
* IMPROVED: Simplified subscription management with two clear tiers

= 1.1.4 =
* NEW: Bulk audio generation feature
* NEW: Manual subscription management capabilities

= 1.1.3 =
* NEW: Automatic language detection for 19+ languages
* NEW: Language-appropriate voice selection
* NEW: Podcast scripts generated in detected language  
* NEW: Delete buttons during and after generation
* IMPROVED: Multi-language podcast quality and naturalness
* IMPROVED: User experience with language detection preview

= 1.1.2 =
* Fix for race conditions during bulk generations

= 1.1.1 =
* Security: Fixed output escaping issues for WordPress.org compliance
* UI: Improved subscription management interface
* Bulk: Enhanced bulk generation with better error handling
* Credits: Fixed credit system synchronization
* Compatibility: Updated for WordPress 6.8

= 1.0.6 =
* Initial public release
* Core podcast generation functionality
* Basic subscription system
* Cloud-hosted service

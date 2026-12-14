# Post2Podcast: AI podcast generator for WordPress

Post2Podcast is a WordPress plugin that turns each blog post into a **two-host AI podcast episode**. Instead of a single text-to-speech voice reading the article word for word, it writes a short conversation between a host and a co-host about the post, voices it, saves the MP3 on your own site and adds an audio player to the post. A built-in **podcast RSS feed** puts the same episodes on Spotify and Apple Podcasts.

- **Install:** [wordpress.org/plugins/post2podcast](https://wordpress.org/plugins/post2podcast/) (or search "Post2Podcast" in Plugins → Add New)
- **Website:** [post2podcast.xyz](https://post2podcast.xyz/) · [Pricing](https://post2podcast.xyz/pricing/) · [Publish on Spotify & Apple Podcasts](https://post2podcast.xyz/podcast-feed/)
- **Demo (50 s):** [youtube.com/watch?v=MHLGttN3Cw4](https://www.youtube.com/watch?v=MHLGttN3Cw4)

## Features

- Two-host conversations written from your post, in the post's language (19 languages)
- 50+ AI voices; pick and preview each host's voice and describe their tone
- Waveform player with 1.5x/2x speed and optional MP3 download
- Podcast feed at `/feed/podcast/` with cover art, category, owner and an AI-voice disclosure on every episode (Apple Podcasts guideline 1.11)
- Automatic episodes for new posts, bulk generation for existing posts
- Transcripts, episode structured data (schema.org `AudioObject`) on the post
- Listener analytics stored on your own site (anonymous sessions, salted IP hashes, no third-party cookies)
- Version history; MP3 files live in `wp-content/uploads` and keep working if you stop using the service

## How it works

The plugin sends the post text and your voice settings to the Post2Podcast service, which writes the script and produces the audio, then returns the MP3 to your site. No API key or AI account is needed. See the [privacy page](https://post2podcast.xyz/privacy/) for what is sent and kept.

**Free:** 10 episodes with every feature. **PRO:** $19.90/month for 300 episodes, ElevenLabs voices with your own key and priority support.

## Repository

This repository mirrors the plugin code released on wordpress.org (`readme.txt` is the canonical changelog). Issues and suggestions are welcome; for support, the [wordpress.org forum](https://wordpress.org/support/plugin/post2podcast/) is the fastest place.

License: GPLv2 or later (see `LICENSE`).

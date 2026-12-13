# Changelog

All notable changes to this project are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project uses [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Fixed

- Word count: the zero width joiner and non-joiner (U+200D, U+200C) no longer split a word, so Malayalam, Hindi, Bengali, Kannada, Sinhala and Persian words spelled with them count once (#7). Word shingles change for text that contains them, so the first save after upgrading may treat such a post as materially changed.
- Figure check: a decimal comma is read as a decimal point, so `3,5` is 3.5, not 35. Commas and full stops are removed only where they fit a Western or Indian grouping, and in `1.234,56` or `1,234.56` the last mark is the decimal point. `3,500` is still read as 3500 (#8).
- Figure check: digits glued after letters of a spaced script (`COVID19`, `iPhone16`, `G20`, `PM2.5`, `A320`) are part of a name and are no longer read as figures, so they are not flagged when the article writes the name without them. Amounts after a currency short form (`Rs500`, `INR500`, `PKR500`, `Tk500`, `Rp5000`, `रु500`), an `x` between figures (`10x20`), fiscal and calendar periods (`FY24`, `FY2025`, `CY25`, `Q1` to `Q4`, `H1`, `H2`, `Q3FY25`, upper case only), numbers followed by a unit (`10km`) and digits next to Chinese, Japanese, Korean or Thai characters (`共有100人`) still count (#9).
- No longer checked: a number written straight after letters in the summary, unless the letters are one of the currency short forms or period prefixes above. A summary that says `iPhone17` when the article says `iPhone16`, or `Top20` when it says `Top10`, is no longer flagged (#9).
- README: the Composer install now works while the Packagist listing is pending. It gives commands that add this repository and llm-json-php as `vcs` sources with `"no-api": true`, so no GitHub token is needed, adds the steps that put the plugin in the site's plugins folder rather than `vendor/` (allowing and requiring `composer/installers`, and `installer-paths` when `composer.json` is not in the WordPress root), and says that the site must load the project's `vendor/autoload.php` for the plugin to find llm-json-php.
- Word count: a long run of Han, Hiragana, Katakana, Thai, Lao, Khmer or Myanmar text no longer makes the count fail and return 0. A Chinese article of about 8,600 characters or more used to count as 0 words, fall under the minimum and never be summarised. Counts for text that worked before are unchanged.
- When llm-json-php is not loaded (for example a Composer install where the site does not load the library) and no caller is supplied by filter, the plugin no longer reports a provider as configured. Settings shows an error notice, Site Health reports the missing library, manual generation says why it is refused, and posts are not queued only to fail with `no_provider` and retry.
- OpenAI-compatible base URL: the plugin sends the API key to this address from the server, so it must now use https and its host must be, and resolve only to, public addresses. Loopback, private, link-local, shared (100.64.0.0/10) and reserved addresses are refused when the settings are saved and again before each call, with a notice on the settings screen and in Site Health. A self-hosted provider on the local network needs the new `TLDR_BLOCK_ALLOW_LOCAL_BASE_URL` constant or the `tldr_block_allow_local_base_url` filter (#26). Upgrading sites that already point at such an address stop generating until they opt in.

## [0.1.0] - 2026-11-19

### Added

- Background generation of a short summary (bullets or one paragraph) for posts above a word minimum, through indianopinion/llm-json-php or a caller supplied by filter.
- Human review: candidates stay pending until a user with `edit_others_posts` approves, edits and approves, rejects, withdraws or restores. Hand-written summaries.
- Change detection with a SHA-256 plus a bottom-k sketch of word 3-shingles, compared with the generated-from text; stale summaries hidden by default.
- Debounced queue on WP-Cron, `gen-queue` when present, or `wp tldr-block run`.
- Daily cap, optional daily cost cap, per-post daily limit, kill switch, one-hour hold on credit exhaustion, retries at 5 minutes, 30 minutes and 2 hours.
- Output validation, figure check and prompt-injection delimiting.
- Automatic insertion, `[tldr]` shortcode, `tldr-block/summary` block, template functions and a REST field.
- Global, per-category and per-post switches; per-category minimum words.
- Block editor panel and classic meta box, review screen, Posts column and filter, settings screen, Site Health test, WP-CLI commands, uninstall routine.
- Soft integration with `spend-meter` and `prompt-library`.

[Unreleased]: https://github.com/IndianOpinion/tldr-block/compare/v0.1.0...HEAD
[0.1.0]: https://github.com/IndianOpinion/tldr-block/releases/tag/v0.1.0

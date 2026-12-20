# Changelog

## 1.4.0 · December 20, 2026

Podcast Index remains the default. Apple Podcasts and Fyyd have separate charts and search views. Find public RSS feeds by URL, page metadata or name using Feedly. Preview a feed before subscribing. Duplicate checks preserve existing subscriptions and keep separate feeds independent. Android remains at 1.0.4.

## 1.3.2 · December 19, 2026

- **Android Auto consolidation (Android 1.0.4, version code 8).** New episodes from cached subscriptions, habitual stations and favourite episodes; personal-library voice media search; next/previous controls for the personal dial and queue, and 30-second seek for single episodes.
- Bounded retry and deduplication for pending playback position and opted-in listening time. Pending intervals remain in memory; process death or long offline periods may lose unsent data. Source permissions, separate feeds and existing account data remain intact.
- DEV desktop head unit validation completed; real-vehicle testing and Google Play review remain pending. No new database or catalog rebuild. Existing Android update notices remain in place.

## 1.3.1 · December 17, 2026

- **Android Auto preview (Android 1.0.3, version code 7).** Browse personal stations, subscribed podcasts, the last unfinished episode and Listen later in the car media interface. Native seek/pause/resume and sequential queue playback. Source policy and consent remain in force. Progress and opted-in listening time are synchronized to the instance; pending intervals are in memory. Device playback and browsing were validated with the DEV3 desktop head unit; real-vehicle testing and Google Play review are not claimed. Sideloaded media apps may require Android Auto developer settings.
- No database or catalog rebuild. Existing Android update notices and authenticated source downloads remain in place.

## 1.3.0 · December 16, 2026

- **More personal listening statistics.** Open **Mis estadísticas** from Home for listening time, active days, streaks, completed episodes, daily trends, a calendar, hourly activity, rankings, known podcast categories, individual podcast statistics and CSV export. Comparisons are shown only when there is enough coverage; older hourly patterns are not inferred.
- **Privacy-first historical totals.** Listening history remains opt-in. The default retention is 30 days; listeners can voluntarily keep only the daily radio/podcast duration totals for one year or indefinitely. Detailed history, hourly activity and automatic episode progress still expire after up to 30 days. Reducing the retention or deleting history also removes the affected aggregates. Expired history is not reconstructed.
- **OPML import and export.** In **Mi cuenta**, export subscriptions as a standard OPML file or preview an import before adding it. Duplicate and blocked feeds are skipped; current subscriptions are neither erased nor reordered. RSS feeds from different sources remain separate. The OPML file does not include history or episode states.
- **Improved RSS playback compatibility.** Eligible audio enclosures with legacy HTTP tracking redirects can use the corresponding HTTPS playback path (including the affected Podcast Index feeds). Publisher restrictions, iVoox consent and download permissions are preserved. No catalog merging or forced provider switching.

Android 1.0.2 (version code 6) is unchanged. This web release requires no catalog rebuild or destructive data migration. The hosted installation is updated separately.


## 1.2.0 · December 15, 2026

Stable release of the validated 1.2.0-dev6 web code and Android 1.0.2 (version code 6). The maintainer confirmed local and hosted validation, including the new Android client signed with the original operator certificate. The internal web version label is retained; this release updates documentation and packaging only.

- Personal podcast folders, persistent episode states and progress bars, and the cross-podcast Listen later queue.
- Compact episode navigation and filters, scrolling long mini-player titles, and simpler radio navigation.
- Indexed, paginated Home podcast suggestions with expansion and collapse; the existing Podcast Index catalog is reused.
- Native background listening clock, respecting optional history consent, and version-aware authenticated APK update notices.
- Preserve existing accounts, collections, catalog and provider restrictions. The source ZIP contains no site-specific APK, credentials or user data.

## 1.2.0-dev6 (validated development preview) · December 15, 2026

- Add Android update notices on entry, version reporting and an isolated configurable HTTPS test client.
- Compile Android 1.0.2 (version code 6); DEV background playback and listening statistics validated on the maintainer’s phone. Official signing and production deployment remain pending.

## 1.2.0-dev5 (development preview) · December 15, 2026

- Add folders, episode states and individual progress, Listen later queue, compact navigation and scrolling long player titles.
- Fix independent episode state synchronization and Home statistics.
- Add indexed, bounded Home podcast suggestions with progressive filters and pagination.
- Add experimental native listening clock source for Android 1.0.2; full build and device validation pending.

## 1.1.0 · December 14, 2026

Stable release of the tested 1.1.0-dev5 web code. The internal label is retained; only packaging and documentation change. The maintainer confirmed the hosted installation and background playback using Android 1.0.1.

Known limitation: local Firefox for Android through Tailscale can suspend playback in the background. The underlying cause is not confirmed.

- Add a customizable Home screen with seven modules, compact navigation shortcuts, a return-to-top control and sign-out.
- Preserve and display episode duration and resume progress when available; check every subscribed podcast for recent episodes with limited concurrency.
- Add optional per-account listening history and 7/30-day statistics, with per-station and per-podcast rankings, 30-day retention, export, erasure and opt-out controls.
- Restore the GitHub sign-in icon and distinguish web installation and authenticated Android download.
- Keep existing accounts, playlists, catalog, content policies and provider consent. Android 1.0.1 and the previous 1.0.4 release remain unchanged.


## 1.0.4 · December 14, 2026

First release in this repository. The web interface remains in Spanish. The Android client has its own version, 1.0.1.

- Load podcast and episode covers directly in the browser. Refresh saved cover references from the local catalog and reuse artwork from existing RSS checks. If an episode image fails, try the other published images and then the show cover.
- Add an in-app legal center, operator settings, privacy controls, a JSON export, account corrections, history clearing, session management and account deletion requests.
- Require an invitation for registration after the first administrator. Remove anonymous guest access. Existing listeners retain their accounts, collections and preferences.
- Keep provider-specific download rules, iVoox consent and content blocks separate from catalog imports. Only enable offline storage for verified sources.
- Provide web source downloads and support authenticated Android package and source downloads. Each operator configures and signs the Android app for their own domain.

See the [installation guide](docs/INSTALLATION.md), [operator guide](OPERATOR.md) and [maintenance guide](docs/MAINTENANCE.md).


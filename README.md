<p align="center">
  <img src="docs/images/sintonauta.svg" width="100%" alt="Sintonauta 1.3.2 — Live radio and podcasts on your own server">
</p>

<p align="center">
  <strong><a href="https://radio.adnanda.es/">Open the hosted site · Invitation required</a></strong> &nbsp; · &nbsp;
  <strong><a href="https://github.com/josemilezana/Sintonauta/releases/download/v1.3.2/Sintonauta-1.3.2-source.zip">Download 1.3.2 (ZIP)</a></strong> &nbsp; · &nbsp;
  <a href="docs/INSTALLATION.md">Self-hosting guide</a> &nbsp; · &nbsp;
  <a href="https://github.com/josemilezana/Sintonauta/releases/tag/v1.3.2">Release notes</a>
</p>

**Sintonauta** lets you switch from live radio to a podcast without losing your place. Arrange stations in your own order, save episodes to playlists and pick up on another device. Run your own instance or sign in to the [hosted site](https://radio.adnanda.es/) with an existing account.

**The app interface is in Spanish.** Registration requires an invitation from the operator. [Read the operator guide](OPERATOR.md) before inviting listeners. The hosted site updates separately from GitHub.

<p align="center">
  <a href="docs/STATISTICS.md"><img src="https://hits.sh/github.com/josemilezana/Sintonauta/public-1-0-4.svg?label=README%20views&amp;color=286a58&amp;labelColor=192e2a" alt="Estimated README views"></a>
  <a href="https://github.com/josemilezana/Sintonauta/releases/tag/v1.3.2"><img src="https://img.shields.io/github/downloads/josemilezana/Sintonauta/v1.3.2/Sintonauta-1.3.2-source.zip?style=flat&amp;label=1.3.2%20ZIP%20downloads&amp;displayAssetName=false&amp;color=286a58&amp;labelColor=192e2a&amp;cacheSeconds=3600" alt="Downloads of the 1.3.2 source ZIP"></a>
  <a href="https://github.com/josemilezana/Sintonauta/stargazers"><img src="https://img.shields.io/github/stars/josemilezana/Sintonauta?style=flat&amp;label=stars&amp;color=286a58&amp;labelColor=192e2a&amp;cacheSeconds=3600" alt="GitHub stars"></a>
  <a href="https://github.com/josemilezana/Sintonauta/forks"><img src="https://img.shields.io/github/forks/josemilezana/Sintonauta?style=flat&amp;label=forks&amp;color=286a58&amp;labelColor=192e2a&amp;cacheSeconds=3600" alt="GitHub forks"></a>
</p>

<p align="center">
  <a href="docs/images/home-v1.3.png"><img src="docs/images/home-v1.3.png" width="31%" alt="Personal Home with listening statistics"></a>
  <a href="docs/images/stats-v1.3.png"><img src="docs/images/stats-v1.3.png" width="31%" alt="Expanded listening statistics dashboard"></a>
  <a href="docs/images/activity-v1.3.png"><img src="docs/images/activity-v1.3.png" width="31%" alt="Listening calendar and weekday activity"></a>
</p>

<p align="center"><em>Personal Home · Statistics dashboard · Listening activity</em></p>

<p align="center">
  <a href="docs/images/radio-v1.3.png"><img src="docs/images/radio-v1.3.png" width="31%" alt="Personal radio dial with fictional stations"></a>
  <a href="docs/images/opml-v1.3.png"><img src="docs/images/opml-v1.3.png" width="31%" alt="OPML import preview with fictional podcast subscriptions"></a>
  <a href="docs/images/retention-v1.3.png"><img src="docs/images/retention-v1.3.png" width="31%" alt="Historical listening statistics retention choices"></a>
</p>

<p align="center"><em>Radio dial · OPML import and export · Retention preferences</em></p>

Screenshots of the actual 1.3.0 web interface in a mobile-sized Chrome viewport, using a separate fictional account and synthetic demonstration data. No listener's real history or account details are shown. Select any screenshot to enlarge it.

## Main branch · 1.4.0

Podcast Index remains the default. Apple Podcasts and Fyyd have separate charts and search views. Find public RSS feeds by URL, page metadata or name using Feedly. Preview a feed before subscribing. Duplicate checks preserve existing subscriptions and keep separate feeds independent.

## What's new in 1.3.2

Android 1.0.4 consolidates the Android Auto preview: new episodes from subscribed feeds, habitual stations, favourite episodes, voice media search, next/previous media controls and bounded retry of pending listening updates. The DEV build was tested using the desktop head unit; real-vehicle testing and distribution certification are still pending. See the [Android guide](android/README.md).

## What's new in 1.3.0

- **More personal listening statistics.** Open **Mis estadísticas** from Home for listening time, active days, streaks, completed episodes, daily trends, a calendar, hourly activity, rankings, known podcast categories, individual podcast statistics and CSV export. Comparisons are shown only when there is enough coverage; older hourly patterns are not inferred.
- **Privacy-first historical totals.** Listening history remains opt-in. The default retention is 30 days; listeners can voluntarily keep only the daily radio/podcast duration totals for one year or indefinitely. Detailed history, hourly activity and automatic episode progress still expire after up to 30 days. Reducing the retention or deleting history also removes the affected aggregates. Expired history is not reconstructed.
- **OPML import and export.** In **Mi cuenta**, export subscriptions as a standard OPML file or preview an import before adding it. Duplicate and blocked feeds are skipped; current subscriptions are neither erased nor reordered. RSS feeds from different sources remain separate. The OPML file does not include history or episode states.
- **Improved RSS playback compatibility.** Eligible audio enclosures with legacy HTTP tracking redirects can use the corresponding HTTPS playback path (including the affected Podcast Index feeds). Publisher restrictions, iVoox consent and download permissions are preserved. No catalog merging or forced provider switching.

Android 1.0.2 (version code 6) is unchanged. This web release requires no catalog rebuild or destructive data migration. The hosted installation is updated separately.

## What's new in 1.2.0

The maintainer validated this release in local MAMP and on the hosted installation. Android 1.0.2 was compiled, tested on a Pixel 7a, signed with the original certificate and deployed. The internal web label remains `1.2.0-dev6` to preserve the exact validated web code. Only release documentation and packaging change.

- Personal podcast folders, episode listening states and progress, and a cross-podcast Listen later queue with sequential playback. Existing subscriptions and lists are preserved.
- Compact episode filters, a back-arrow control, scrolling long titles in the mini player, and simplified radio navigation.
- Improved Home statistics and optional listening history; automatic episode progress follows the existing consent choice. Manual states are independent and can be cleared in account privacy controls. Automatic progress is retained for up to 30 days, subject to activity-driven cleanup.
- Home podcast suggestions use indexed, paginated queries on the existing local Podcast Index catalog without FTS5 or a global result count. Suggestions exclude subscribed, duplicate and restricted shows and can be expanded or collapsed.
- Android 1.0.2 adds a native listening clock for background statistics. The isolated DEV build was compiled, signed for testing and validated by the maintainer on a Pixel 7a against local MAMP. The official build was signed with the original operator certificate and the maintainer confirmed the production deployment. A version-aware update notice offers authenticated APK downloads only when the installed release metadata and file digests match. No APK is published in this repository.

To package the release checkout, run `python3 -B tools/auditar.py` and `python3 -B tools/fuentes.py "$HOME/Sintonauta-1.2.0-source.zip"`. Keep the archive outside the checkout and preserve existing private configuration, accounts and catalog. Use the matching archive when deploying this version.

## What's new in 1.1.0

Version 1.1.0 includes a personalized Home screen. The maintainer validated the hosted IONOS installation and confirmed uninterrupted background playback with the existing Android APK. The internal web version label remains `1.1.0-dev5` to match the tested deployment. The web application and Android 1.0.1 code are unchanged from the tested commit; this release updates only packaging and documentation. The current screenshot gallery has been refreshed for 1.3.0.

- Seven independent modules: greeting, continue listening, six most-listened stations, new episodes, recent listening, podcast discovery and personal statistics.
- Home opens by default. Each account can reorder and hide modules; quick-access icons, a return-to-top control and sign-out are available from Home.
- Resume shows the saved position and total episode duration when available. New episodes are checked across all subscriptions with bounded concurrency, respecting source and connection permissions.
- Personal listening statistics cover 7 or 30 days, including daily activity, radio/podcast totals and up to five stations or podcasts plus an Others category. Earlier unclassified podcast listening cannot be attributed retrospectively.
- Listening history is optional and requires confirmation before recording. The preference is suggested for users who have not decided; explicit opt-outs are respected. It is stored by the instance, kept for up to 30 days with activity-driven cleanup, and can be exported or cleared in account settings. No external analytics service is used. Recommendations use the local Podcast Index catalog and subscriptions/preferences, not external AI.
- The sign-in screen restores the GitHub icon and provides web installation and Android download options. APK download requires authentication and an operator-provided package; this update does not rebuild Android.

For development, check out the appropriate tag or `main`, verify the distribution with `python3 -B tools/auditar.py`, and build the matching source ZIP using `python3 -B tools/fuentes.py "$HOME/Sintonauta-1.1.0-source.zip"`. Keep it outside the checkout until deploying it as `radio-app/includes/sintonauta-source.zip`. Preserve existing configuration, accounts and catalog. Do not deploy the 1.0.4 source ZIP with the new code. HTTPS is required outside localhost; configure trusted reverse proxies at the server, not by accepting untrusted forwarded headers.

**Known limitation:** in local Firefox for Android tests through Tailscale, background radio and podcast audio paused and resumed on return to the browser. The issue persisted with Home JavaScript excluded; its cause has not been confirmed. The existing native Android APK worked in background playback on the hosted installation.

## Listening with Sintonauta

- **Live radio.** Find Spanish stations through Radio Browser. Drag favorites into order. When coverage drops, the player retries until you stop or change the station.
- **Podcast discovery.** Search a local Podcast Index catalog by title, creator or topic. Combine language, category and provider filters. Relevance favors exact titles and active shows with a publishing history. Choose iVoox for a link to its weekly top 100.
- **Episode controls.** Adjust speed, set a sleep timer, keep favorites and save authorized episodes for offline listening. Downloads start disabled until the operator verifies permission. iVoox playback requires permission and a connection.
- **Separate accounts.** Invite other listeners without sharing collections. Keep a personal device signed in for up to 90 days at a time, renewed with use. Sign out from Home or the account screen.
- **Privacy controls.** Export account data, review active sessions, clear playback history and choose whether to load external covers. Podcast and episode artwork loads directly from the publisher.

A fresh installation starts with empty station and podcast collections. The TV tab is a placeholder.

## Sintonauta on your phone

Choose the [web installation option](docs/INSTALLATION.md#install-the-web-app) on the sign-in screen. Select your device and browser to see how to add Sintonauta to your home screen.

<p align="center">
  <a href="docs/images/sign-in-v1.3.png"><img src="docs/images/sign-in-v1.3.png" width="31%" alt="Sintonauta 1.3.0 sign-in screen"></a>
</p>

<p align="center"><em>Sign in and install the web app</em></p>

The optional [Android client](android/README.md) uses Media3 to keep radio and podcasts playing when you switch apps or lock your phone. You can pause, resume or seek from the lock screen. If you install the web app, your browser handles playback.

## Run your own instance

The steps below refer to the packaged 1.3.2 release. The web interface reports version `1.3.2`.

Use PHP 8.3 or later, Python 3 for the tools and HTTPS outside localhost. The [installation guide](docs/INSTALLATION.md) lists PHP extensions, storage settings and the optional SQLite catalog.

1. [Verify the download](docs/INSTALLATION.md#verify-the-release-zip), then extract the [source ZIP](https://github.com/josemilezana/Sintonauta/releases/download/v1.3.2/Sintonauta-1.3.2-source.zip) into a private directory. Before editing, run `python3 -B tools/auditar.py` in its root.
2. Copy the verified ZIP to `radio-app/includes/sintonauta-source.zip` in the deployment copy. Serve only `radio-app/`. Set a private data directory, protect internal files and use the same configuration for the web server and command line.
3. Initialize and check storage from the project root.

   ```sh
   php tools/almacen.php iniciar
   php tools/almacen.php verificar
   ```

4. Create the first administrator in the app on localhost or run `python3 -B tools/admin.py` on a private remote terminal.
5. Start with radio. [Import Podcast Index](docs/INSTALLATION.md#podcast-index) when you want the searchable catalog.

**Already running Sintonauta?** Follow the [upgrade and rollback guide](docs/MAINTENANCE.md#upgrade-an-existing-site). Version 1.3.2 reuses the v2 catalog and existing accounts. The web release includes source for Android 1.0.4. The native client measures background listening with history enabled; update notices compare the installed version with the verified release offered by the site. Each operator builds and signs a client for their own domain.

## Running an independent site

Each operator chooses the sources, handles user data and manages permissions for their own installation. The software license grants no rights to third-party audio, images or catalogs. Review the [operator guide](OPERATOR.md), [content policy](CONTENT_POLICY.md) and [responsibility notice](DISCLAIMER.md).

## Data and project activity

Your server handles catalog searches. Your device connects to publishers for playback. Review [network connections](docs/CONNECTIONS.md) and [privacy](PRIVACY.md) before inviting listeners.

The download counter tracks the ZIP attached to release 1.3.2. Repeated downloads count. GitHub's automatic archives and Git clones are separate. [How to read the statistics](docs/STATISTICS.md) · [Contributors](https://github.com/josemilezana/Sintonauta/graphs/contributors) · [Changelog](CHANGELOG.md)

## Help and contributions

[Josemi Lezana](https://github.com/josemilezana) created and maintains Sintonauta.

- [Report a bug](https://github.com/josemilezana/Sintonauta/issues) with your version and steps to reproduce it. Use fictional data.
- Follow the [private reporting process](SECURITY.md) for security issues and the [rights contact process](TAKEDOWN.md) for content concerns.
- Read the [contribution guide](CONTRIBUTING.md), [test plan](docs/TESTING.md) and [security checklist](docs/SECURITY.md) before submitting code.

## License

Sintonauta's original code is available under [AGPL-3.0-only](LICENSE). See [source distribution](LICENSING.md) and [third-party licenses](THIRD_PARTY_LICENSES.md). Publishers retain the rights to their broadcasts, episodes, artwork and brands.

[Credits](NOTICE.md) · [Content policy](CONTENT_POLICY.md) · [Disclaimer](DISCLAIMER.md)


<p align="center">
  <img src="docs/images/sintonauta.svg" width="100%" alt="Sintonauta 1.0.4 — Live radio and podcasts on your own server">
</p>

<p align="center">
  <strong><a href="https://radio.adnanda.es/">Open the hosted site · Invitation required</a></strong> &nbsp; · &nbsp;
  <strong><a href="https://github.com/josemilezana/Sintonauta/releases/download/v1.0.4/Sintonauta-1.0.4-source.zip">Download 1.0.4 (ZIP)</a></strong> &nbsp; · &nbsp;
  <a href="docs/INSTALLATION.md">Self-hosting guide</a> &nbsp; · &nbsp;
  <a href="https://github.com/josemilezana/Sintonauta/releases/tag/v1.0.4">Release notes</a>
</p>

**Sintonauta** lets you switch from live radio to a podcast without losing your place. Arrange stations in your own order, save episodes to playlists and pick up on another device. Run your own instance or sign in to the [hosted site](https://radio.adnanda.es/) with an existing account.

**The app interface is in Spanish.** Registration requires an invitation from the operator. [Read the operator guide](OPERATOR.md) before inviting listeners. The hosted site updates separately from GitHub.

<p align="center">
  <a href="docs/STATISTICS.md"><img src="https://hits.sh/github.com/josemilezana/Sintonauta/public-1-0-4.svg?label=README%20views&amp;color=286a58&amp;labelColor=192e2a" alt="Estimated README views"></a>
  <a href="https://github.com/josemilezana/Sintonauta/releases/tag/v1.0.4"><img src="https://img.shields.io/github/downloads/josemilezana/Sintonauta/v1.0.4/Sintonauta-1.0.4-source.zip?style=flat&amp;label=1.0.4%20ZIP%20downloads&amp;displayAssetName=false&amp;color=286a58&amp;labelColor=192e2a&amp;cacheSeconds=3600" alt="Downloads of the 1.0.4 source ZIP"></a>
  <a href="https://github.com/josemilezana/Sintonauta/stargazers"><img src="https://img.shields.io/github/stars/josemilezana/Sintonauta?style=flat&amp;label=stars&amp;color=286a58&amp;labelColor=192e2a&amp;cacheSeconds=3600" alt="GitHub stars"></a>
  <a href="https://github.com/josemilezana/Sintonauta/forks"><img src="https://img.shields.io/github/forks/josemilezana/Sintonauta?style=flat&amp;label=forks&amp;color=286a58&amp;labelColor=192e2a&amp;cacheSeconds=3600" alt="GitHub forks"></a>
</p>

<p align="center">
  <a href="docs/images/radio.png"><img src="docs/images/radio.png" width="31%" alt="Six stations on a personal dial with the mini player open"></a>
  <a href="docs/images/discovery.png"><img src="docs/images/discovery.png" width="31%" alt="Podcast search with category, language and provider filters"></a>
  <a href="docs/images/player.png"><img src="docs/images/player.png" width="31%" alt="An episode playing with the timeline, speed and sleep timer controls expanded"></a>
</p>

<p align="center"><em>Radio dial · Podcast search · Episode player</em></p>

These screenshots show Sintonauta 1.0.4 in a mobile browser with a sample station list, podcast catalog and episodes. Select any screenshot to enlarge it.

## Listening with Sintonauta

- **Live radio.** Find Spanish stations through Radio Browser. Drag favorites into order. When coverage drops, the player retries until you stop or change the station.
- **Podcast discovery.** Search a local Podcast Index catalog by title, creator or topic. Combine language, category and provider filters. Relevance favors exact titles and active shows with a publishing history. Choose iVoox for a link to its weekly top 100.
- **Episode controls.** Adjust speed, set a sleep timer, keep favorites and save authorized episodes for offline listening. Downloads start disabled until the operator verifies permission. iVoox playback requires permission and a connection.
- **Separate accounts.** Invite other listeners without sharing collections. Keep a personal device signed in for up to 90 days at a time, renewed with use. Sign out from the top right of the account screen.
- **Privacy controls.** Export account data, review active sessions, clear playback history and choose whether to load external covers. Podcast and episode artwork loads directly from the publisher.

A fresh installation starts with empty station and podcast collections. The TV tab is a placeholder.

## Sintonauta on your phone

Choose the [web installation option](docs/INSTALLATION.md#install-the-web-app) on the sign-in screen. Select your device and browser to see how to add Sintonauta to your home screen.

<p align="center">
  <a href="docs/images/sign-in.png"><img src="docs/images/sign-in.png" width="31%" alt="Sintonauta 1.0.4 sign-in screen with privacy information and the option to stay signed in"></a>
  <a href="docs/images/install.png"><img src="docs/images/install.png" width="31%" alt="Built-in installation instructions for Chrome and Brave on Android"></a>
</p>

<p align="center"><em>Sign in · Install the web app</em></p>

The optional [Android client](android/README.md) uses Media3 to keep radio and podcasts playing when you switch apps or lock your phone. You can pause, resume or seek from the lock screen. If you install the web app, your browser handles playback.

## Run your own instance

Use PHP 8.3 or later, Python 3 for the tools and HTTPS outside localhost. The [installation guide](docs/INSTALLATION.md) lists PHP extensions, storage settings and the optional SQLite catalog.

1. [Verify the download](docs/INSTALLATION.md#verify-the-release-zip), then extract the [source ZIP](https://github.com/josemilezana/Sintonauta/releases/download/v1.0.4/Sintonauta-1.0.4-source.zip) into a private directory. Before editing, run `python3 -B tools/auditar.py` in its root.
2. Copy the verified ZIP to `radio-app/includes/sintonauta-source.zip` in the deployment copy. Serve only `radio-app/`. Set a private data directory, protect internal files and use the same configuration for the web server and command line.
3. Initialize and check storage from the project root.

   ```sh
   php tools/almacen.php iniciar
   php tools/almacen.php verificar
   ```

4. Create the first administrator in the app on localhost or run `python3 -B tools/admin.py` on a private remote terminal.
5. Start with radio. [Import Podcast Index](docs/INSTALLATION.md#podcast-index) when you want the searchable catalog.

**Already running Sintonauta?** Follow the [upgrade and rollback guide](docs/MAINTENANCE.md#upgrade-an-existing-site). Version 1.0.4 reuses the v2 catalog and existing accounts. The web release includes source for Android 1.0.1. Each operator builds and signs a client for their own domain.

## Running an independent site

Each operator chooses the sources, handles user data and manages permissions for their own installation. The software license grants no rights to third-party audio, images or catalogs. Review the [operator guide](OPERATOR.md), [content policy](CONTENT_POLICY.md) and [responsibility notice](DISCLAIMER.md).

## Data and project activity

Your server handles catalog searches. Your device connects to publishers for playback. Review [network connections](docs/CONNECTIONS.md) and [privacy](PRIVACY.md) before inviting listeners.

The download counter tracks the ZIP attached to release 1.0.4. Repeated downloads count. GitHub's automatic archives and Git clones are separate. [How to read the statistics](docs/STATISTICS.md) · [Contributors](https://github.com/josemilezana/Sintonauta/graphs/contributors) · [Changelog](CHANGELOG.md)

## Help and contributions

[Josemi Lezana](https://github.com/josemilezana) created and maintains Sintonauta.

- [Report a bug](https://github.com/josemilezana/Sintonauta/issues) with your version and steps to reproduce it. Use fictional data.
- Follow the [private reporting process](SECURITY.md) for security issues and the [rights contact process](TAKEDOWN.md) for content concerns.
- Read the [contribution guide](CONTRIBUTING.md), [test plan](docs/TESTING.md) and [security checklist](docs/SECURITY.md) before submitting code.

## License

Sintonauta's original code is available under [AGPL-3.0-only](LICENSE). See [source distribution](LICENSING.md) and [third-party licenses](THIRD_PARTY_LICENSES.md). Publishers retain the rights to their broadcasts, episodes, artwork and brands.

[Credits](NOTICE.md) · [Content policy](CONTENT_POLICY.md) · [Disclaimer](DISCLAIMER.md)

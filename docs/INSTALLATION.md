# Self-hosting Sintonauta

The web app is in Spanish. This guide describes controls in English and retains the command names and paths that the software expects. For an existing installation, start with the [upgrade procedure](MAINTENANCE.md#upgrade-an-existing-site).

## Requirements

- PHP 8.3 or later in the web server and CLI, with sessions, JSON, filters, hash, ctype, cURL, OpenSSL, DOM, SimpleXML and libxml. Enable PDO and PDO_SQLite with FTS5 for podcast search. The server needs DNS and outbound HTTPS for directories, shows and feeds.
- HTTPS outside localhost. The supplied rules target Apache 2.4 with overrides for `Options`, `FilesMatch` and `Require`. Configure equivalent restrictions on other servers. PHP needs private storage with file locks, same-filesystem renames and a usable temporary directory.
- Python 3.6 or later on macOS or Linux for the tools, with `fcntl`. Use a maintained Python version where possible. Catalog imports require SQLite with FTS5. You can build the database on another machine and transfer it privately. PHP does not have to execute Python.
- SMTP over TLS for invitation emails, verification codes and password recovery. PHPMailer is bundled. You can create the first administrator and sign in before setting up email.
- A browser with local storage, IndexedDB and a service worker for offline listening. Keep the same origin, port, path and profile. Mobile devices and browsers may defer background work.

## Verify the release ZIP

The packaged 1.2.0 release contains the validated web code identified internally as 1.2.0-dev6. For a modified service, audit the checkout and generate its matching source archive using `tools/fuentes.py`; do not reuse an older archive.

For the [source ZIP attached to v1.2.0](https://github.com/josemilezana/Sintonauta/releases/download/v1.2.0/Sintonauta-1.2.0-source.zip), run this command in the download directory on macOS or Linux.

```sh
shasum -a 256 Sintonauta-1.2.0-source.zip
```

Compare the digest to the checksum in the [release notes](https://github.com/josemilezana/Sintonauta/releases/tag/v1.2.0). GitHub builds its automatic archives separately. This checksum applies only to the named ZIP.

## Install

1. Extract the source archive outside the web root. From the project root, run `python3 -B tools/auditar.py` before changing anything. Keep the original ZIP and check its SHA-256 against the release notes.
2. Place the verified ZIP at `radio-app/includes/sintonauta-source.zip` in the deployed copy only. Check the source download after signing in. Point a virtual host or alias at `radio-app/` only. Keep the repository, tools, backups, SQLite catalog and distribution documentation private. Disable directory listing and public PHP errors. Verify that `config.php`, `config.example.php`, `stations.php` and files under `includes/`, `docs/` and `datos-radio/` return HTTP 403 or 404.
3. For a remote site, copy `radio-app/config.example.php` to a private path outside the repository. Set `app_public_url` to the public HTTPS address including any subdirectory. Set `RADIOAPP_CONFIG` to the absolute path of this file for both PHP and the shell. Restrict its permissions. Configure the web server to supply the actual HTTPS status and client address. Trust forwarded information only from configured proxies.
4. Choose a dedicated private directory for account data. Configure `data_dir` or `RADIOAPP_DATA_DIR`. Existing installations may use `datos-radio/` under the app. Preserve that path when upgrading. Startup stops if switching stores would leave existing accounts behind.
5. Under the identity that will access the data, run these commands in the project root.

```sh
php tools/almacen.php iniciar
php tools/almacen.php verificar
```

The first command prepares the directory if needed. Open the home page on localhost to create the administrator. On a remote system with no accounts, use a private terminal with PHP and Python available.

```sh
python3 -B tools/admin.py
```

The wizard prompts twice for a hidden password and uses the app's account creation code. It refuses to initialize a second administrator. For older sites with a shared password, follow the conversion screen at sign-in. Existing accounts keep their credentials. Configure email and the operator contact in the account screen. Review [operator responsibilities](../OPERATOR.md).

### Configuration

| Environment variable | File setting or fallback | Purpose |
| --- | --- | --- |
| `RADIOAPP_CONFIG` | `radio-app/config.php` | Private PHP file returning an array |
| `RADIOAPP_PUBLIC_URL` | `app_public_url` | HTTPS address for invitations and recovery |
| `RADIOAPP_DATA_DIR` | `data_dir` | Account storage |
| `RADIOAPP_PODCAST_INDEX_DB` | `podcast_index_db` | Absolute path to the catalog database |
| `RADIOAPP_LEGACY_PODCASTS` | Internal compatibility directory | Private legacy iVoox and RTVE JSON |
| `RADIOAPP_SOURCE_URL` | `source_url` | HTTPS link to the exact deployed source |

Environment settings take priority. HTTP requires both a loopback connection and a matching host, including localhost, IPv4 or IPv6 loopback. A remote instance needs the public URL to generate links. Set the same catalog path for PHP and the importing tools.

## Install the web app

Open your site's sign-in screen in the device browser. Use the web installation button below the form and confirm the native prompt if offered. The guide supports switching between platforms and browsers and is also readable without JavaScript.

- **Android** supports instructions for Chrome, Brave, Firefox, Edge and Samsung Internet. A shortcut may still open in the browser.
- **iPhone and iPad** users can use Safari's Share menu and choose Add to Home Screen. Enable Open as Web App if offered. Other browsers may have a similar Share menu.
- **Desktop** instructions cover Chrome, Brave, Edge, Safari and Firefox. Some versions offer only shortcuts.

Use HTTPS. Check that the manifest, icons and `downloads-worker.js` share the installation's origin and base path. HTTP on a LAN address can limit installation. Live radio needs a connection. Save supported episodes on that device before going offline.

## Optional Android download

The web app runs independently. You can [build Android 1.0.1](../android/README.md) for a dedicated HTTPS domain to support background listening. Upgrade existing clients with the same application ID and signing certificate. Validate the package and host and keep keys off the server and out of Git. For sites that also use a Trusted Web Activity, maintain the correct domain associations at `.well-known/assetlinks.json` without removing existing entries.

After verifying the clean distribution, an operator can provide these files in the deployed copy under `radio-app/includes/android/`.

| File | Contents |
| --- | --- |
| `Sintonauta.apk` | Signed client for this site |
| `fuentes.zip` | Corresponding client source, build instructions and licenses |
| `info.json` | Metadata published after both files are in place |

Set `version` to `1.0.1`, `host` to the domain name and `bytes` to the integer APK size. Set `sha256` and `source_sha256` to the lowercase hexadecimal digests of the APK and source ZIP. Check that signed-out requests are denied. After signing in, check `android.php` and `android.php?fuentes=1`. Verify both complete downloads, including hashes and lengths, even if HEAD omits the length. Verify the APK signature and confirm that direct access under `includes/` is blocked.

## Podcast Index

A new installation does not include the [catalog](https://podcastindex.org/datasets#catalog). Allow disk space for the [compressed database](https://public.podcastindex.org/podcastindex_feeds.db.tgz), extracted original, new indexed database and previous catalog. Set a private path and run the importer from the project root.

```sh
export RADIOAPP_PODCAST_INDEX_DB="$HOME/radioapp-datos/podcastindex.v2.sqlite"
python3 -B radio-app/includes/actualizar_podcast_index.py --destino "$RADIOAPP_PODCAST_INDEX_DB"
php tools/almacen.php verificar
```

With no input argument the importer requests the official download over HTTPS. Supply `--archivo` for an existing TGZ or `--sqlite` for the original database. Use `--fecha-edicion YYYY-MM-DD` for a known edition date. The importer validates the application ID, builds and checks a temporary database and activates it by rename. Keep an independent backup. The `.v2.sqlite` suffix identifies the enriched format.

New files are private by default. If the importer and web processes use different identities, configure group read access and directory traversal narrowly. Check the edition, search and second page in the web app. Optional timing diagnostics are available with the following command.

```sh
php radio-app/includes/probar_podcast_index.php "$RADIOAPP_PODCAST_INDEX_DB"
```

### Relevance in 1.0

An exact normalized title ranks first, followed by other title matches, creator matches and remaining results. Within each group, and when browsing without a search term, the first tier requires at least 100 episodes, a history of two years and activity in the last 30 days of the catalog edition. The next tier requires 12 episodes and activity in 90 days. All other results remain available. Within each tier the latest episode date comes first, with the feed ID breaking ties. Explicit sort choices and special collections retain their own order.

The local snapshot contains no play counts. Selecting iVoox shows a link to the publisher's weekly chart. Opening it is optional and does not send the search query.

## Data compatibility and sign-in

`radio_accounts()` in `includes/accounts.php` defines account schema 1. Account data lives in a protected JSON payload in `usuarios.php`. Preserve per-account libraries, legacy station data and the associated private configuration. Run this read-only compatibility check before upgrading.

```sh
php tools/almacen.php migrar
```

Version 1.2.0 reuses the v2 catalog without rebuilding it. Keep the private legacy directory for accounts that reference older curated shows. Check the web and CLI extension sets, sign-in, station playback, tab navigation, podcast filtering, saved positions, offline playback and sign-out.

The checked sign-in option creates a separate HttpOnly, SameSite=Lax cookie, marked Secure on HTTPS. It contains 32 random bytes represented in hexadecimal. The optional `devices` record stores a SHA-256 digest, account ID and version, expiry, seat and offline reference. The 90-day window renews at most once per day. Each account can remember 16 devices. The earliest expiry is retired first. An expired PHP session can be restored after checking credentials, account state and capacity. The app preserves offline time limits.

Sign in once with the box checked to enable this feature on an existing device. Uncheck it on shared computers. Sign-out revokes one device. Password changes and resets invalidate all remembered access. Offline sign-out blocks local playback and completes on the next connected visit.

## Before inviting listeners

Configure the operator and a monitored public contact in the account settings. Both fields are required before inviting listeners. Include the site's privacy notice and the exact corresponding source. A server-configured source link takes precedence. Check the sign-in screen and account panel with and without an account. Review the [license](../LICENSING.md), service permissions and the Spanish in-app notices in `radio-app/avisos.html`. Adapt the notices to your operation. Check iVoox permission and browser requests before sharing the installation.

### Invitation review

Run the read-only CLI diagnostic with the site's private configuration. Replace the example path with the active web directory. It reports counts without addresses or codes.

```sh
php tools/invitaciones.php /path/to/radio-app
```

The app does not schedule purges. If your retention policy allows it, the tool can remove invitations that expired more than 90 days ago. For this optional operation, stop writes, verify the backup and supply `--aplicar` followed by an existing private directory with mode 700 outside all public directories. Run the read-only check again afterward.

### Erasure requests

Receive requests privately and verify identity proportionately. Review the account, permissions, identifiers, preferences, stations, library, presence, invitations, recovery, mail, logs and related backups. Check device storage separately. Deactivating an account retains its data. Protect other listeners, shared catalogs and the sole administrator. Record the outcome and avoid restoring erased records from backups. This release offers contact and invitation review. Account erasure requires operator action.

## Android 1.0.2 update

For a modified checkout, audit and build a matching ZIP with `python3 -B tools/fuentes.py "$HOME/Sintonauta-1.2.0-source.zip"`. The unmodified release archive is not the matching source for a modified service. Preserve the existing catalog and private configuration. Android 1.0.2 was validated locally and the maintainer confirmed the hosted deployment with the original signing identity. Publish the matching signed official APK, source archive and release metadata together, preserving the existing signing identity. Verify authenticated downloads and the update notice; do not publish the DEV or unsigned APK.

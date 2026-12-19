# Maintenance and recovery

## Local development

Keep the clean project outside the web root. On macOS, the public installer can create a **new** MAMP instance at `htdocs/radio-app` and check that same version. Use `--mamp` with another MAMP root if needed. Stop Apache before installation.

```sh
python3 -B tools/mamp.py instalar
python3 -B tools/mamp.py verificar
```

Place the verified source ZIP at `htdocs/radio-app/includes/sintonauta-source.zip` inside your MAMP installation. Start Apache and open the local site. Keep your development checkout separate from the running copy. The public installer preserves an existing installation and stops if it encounters a different version or unexpected local edits.

## Upgrade an existing site

**Release 1.3.2 (web label 1.3.2):** the public installer still creates new MAMP instances only. Existing sites should stage the updated code separately, retain their private data, catalog and configuration, and follow the backup and verification steps below. No new account schema conversion is required for Home; optional preferences and statistics are added to existing accounts. Build the matching source ZIP with `tools/fuentes.py` from the exact distributed tree. Do not overwrite locally configured proxy settings. Replace the Android package only with a verified signed update for your installation, together with its corresponding source and metadata. Verify the exact deployed code and source package; do not overwrite local configuration.

1. Extract and verify 1.3.2 in a separate private folder. Review changes against the version you run. Preserve your site's configuration, ownership, permissions, URL, storage paths, catalog and customizations.
2. Stop writes. Back up the current code, private settings and data together. Include the external catalog, legacy references and site-specific Android files separately. Test the backup in isolation.
3. Point the new copy's CLI at the existing private configuration. Run `php tools/almacen.php migrar` and `php tools/almacen.php verificar`. Home requires no destructive account schema conversion or v2 catalog rebuild from 1.0.4. Existing listeners may see a terms review. Verify the new invitation and download policies.
4. Stage only public web files. Preserve the existing runtime data and access rules. Switch releases atomically when possible. If updating files individually, activate `index.php` last and keep the site offline until complete.
5. Check the version, private-file protections, station playback, account data, search, login and sign-out. Verify the exact source link, refresh open tabs and test installed clients online. Resume normal traffic after validation.

## Backups and rollback

For MAMP, `python3 -B tools/mamp.py backup` creates an additional manual copy of local configuration and account data. Back up external paths yourself. `python3 -B tools/mamp.py volver` is only for a matching recorded upgrade with a valid rollback receipt. A fresh public installation has no previous version to restore.

For a manual rollback, stop writes and preserve another copy of the current state. Verify checksums and restore the previous code with the correct configuration and access rules. Check data compatibility before restoring any private records. Preserve changes made since the original backup. When rolling back across remembered sign-in support, revoke remembered devices first if needed. Test a restored copy before switching back. Clear stale interface caches by reopening the app online. Server backups exclude browser audio.

## Verify the distribution

Run these checks in an unmodified source tree. The audit checks paths, file hashes, distribution boundaries and common signs of private material. Compare the ZIP digest with the release notes from a trusted source.

```sh
python3 -B tools/auditar.py
python3 -B tools/dependencias.py
python3 -B tools/tablas.py
node --test radio-app/docs/pruebas_reconexion_0_9_1.cjs
```

Use a separate branch for changes. Follow the [test plan](TESTING.md). Keep generated files, secrets, deployments, account data and database dumps outside Git. Build Android in another working copy. Review the exact file list and update `DISTRIBUTION.sha256` when preparing a release. It lists every distributed file except itself in sorted path order with a lowercase SHA-256, two spaces and the relative path. Exclude Git metadata.

## Package the source

```sh
python3 -B tools/fuentes.py "$HOME/Sintonauta-1.3.2-source.zip"
```

Use a new path outside the project. The tool audits the public distribution, writes a ZIP, verifies its contents and prints the digest. It does not publish. Compression may vary with zlib versions. Compare extracted files against the manifest. For a modified service, provide the matching source including your modifications.

## Reproduce the tables

Using the inputs in [third-party licenses](../THIRD_PARTY_LICENSES.md), run the offline check with your local paths.

```sh
python3 -B tools/tablas.py --iso /path/to/iso-codes/json --categorias /path/to/categories.json
```

The transformation combines alpha-2 and alpha-3 codes, omits mis, mul, qaa-qtz, und and zxx, and sorts the results. Three-letter and bibliographic codes map to the shorter form where available. Compatibility aliases include gr→el, jp→ja, iw→he, in→id, ji→yi and cz→cs. The tool compares the language JSON byte for byte and validates category IDs and English names. The local labels and grouping keep their own checksum.

## App icon

The vector source is `radio-app/assets/icon.svg`. Regenerate installation images before computing release hashes.

```sh
inkscape radio-app/assets/icon.svg --export-width=192 --export-filename=radio-app/assets/icon-192.png
inkscape radio-app/assets/icon.svg --export-width=512 --export-filename=radio-app/assets/icon-512.png
```

## 1.2.0 upgrade and Android update

Preserve the account and per-account podcast collection files. Folders, states, progress and the Listen later queue are additive account data; no catalog rebuild is required. Verify privacy export and history erasure, existing playlists, queue order, episode states, Home suggestions and rollback without restoring old user data. The hosted Android 1.0.2 update was signed with the original certificate and validated by the maintainer; independent operators must verify their own signed build before replacing 1.0.1. Update metadata, signed APK and matching Android source atomically; the notice compares version codes and checks both digests. The public metadata endpoint exposes only availability and version, never credentials or file paths.

## 1.3.0 upgrade

Preserve existing account collections, catalog and provider policy. OPML and the listening statistics are additive; there is no database migration or catalog reimport. Ensure the source ZIP matches the deployed web code. Verify the OPML preview, export and duplicate behavior, existing RSS playback rules, statistics with and without history, retention changes, export and erasure. Reducing retention intentionally removes older aggregates. A code rollback must preserve user data but will not expose the new history options. Keep Android 1.0.2 and its existing signed APK and metadata unchanged.


## 1.3.2 upgrade

Update the authenticated car.php endpoint and the signed Android 1.0.4 APK, corresponding source and metadata together. The endpoint remains compatible with Android 1.0.3 clients. Verify new episodes, frequent stations, favourites, voice query handling, next/previous media controls and sync retries. Test while parked. No schema or catalog migration is required. The exact source ZIP must match the web version. Verify signed-out access denial, account-specific browsing, progress and optional statistics; the Android Auto integration is a preview.

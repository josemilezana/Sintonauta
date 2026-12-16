# Release test plan

Use an isolated site, fictional accounts and audio you have permission to test. Record the commit, versions and device for each run. These instructions describe checks to perform, including physical-device checks.

## Clean archive

```sh
python3 -B tools/auditar.py
python3 -B tools/dependencias.py
python3 -B tools/tablas.py
php tools/almacen.php verificar
node --test radio-app/docs/pruebas_reconexion_0_9_1.cjs
```

Run the PHP check with the same private configuration and permissions as the app. Check PHP syntax and JavaScript parsing. Verify the archive and confirm it contains no credentials, accounts, APK, database, audio or preselected stations and shows. Test a new MAMP installation and a second verification. Confirm the installer declines to overwrite a modified site.

## First use and accounts

1. Check direct access restrictions for configuration, data, includes, documentation and backups on the actual HTTP server. Check the visible version, notices, public contact and access policy while signed out. Verify the source download after signing in.
2. Create the first administrator. Verify the station list and library start empty. Add and reorder stations. Test independent accounts, an invitation and rejection of guest access.
3. Sign in from two browser profiles. Remove the PHP session in the test environment and reopen with the remembered cookie. Confirm identity, capacity checks and form protection, including a rejected invalid form token.
4. Sign out from the top right of one account screen. Verify the old cookie cannot restore access and the second device stays signed in. Change and reset the password and verify old remembered credentials stop working. Try a disabled account and an expired or modified credential.
5. Test sign-in with remembering disabled, blocked anonymous access, offline sign-out followed by reconnection and sign-out when capacity is full. Check dialog icons, accessible names, keyboard focus and layout at narrow widths.
6. Using test mailboxes, verify SMTP encryption, invitations, short-lived registration codes, resend limits and recovery. Confirm public contact and private reporting links work without exposing real user data. Check invitation review in read-only mode first.

## Podcast search and local audio

- Import a test Podcast Index snapshot. Check exact titles, title fragments, creators, categories, language, publisher, missing dates and explicit sort choices. Test both sides of the 50,000-result threshold. Check consecutive pages for omissions, duplicates and stable tie-breaking. Confirm a changed catalog resets stale cursors.
- Select iVoox. Check the weekly chart link appears only for that provider and stays idle until clicked. Test browsing without text and returning from a show without losing filters.
- Test catalog and RSS artwork, a failed thumbnail, external image opt-out and a revoked iVoox choice. Try an authorized download and a feed that blocks browser requests. Check that the browser requests the publisher's file directly. Confirm the site does not proxy audio. Check an existing download offline, resume, playback speed, favorites, queue and sign-out. Verify account isolation after switching profiles.

## iVoox

Reject the connection and search the local catalog. Confirm no request for the identified iVoox feed or artwork. Allow it and stream an episode. Check the show, player, favorites and playlists for download restrictions. Repeat with provider metadata, a catalog entry and an audio URL. Verify recognized final redirects cannot be saved. Withdraw permission during playback and reload other sessions. Reopen online to update the service worker. Recognized old copies must remain unavailable offline and removable without deleting the associated favorites or lists.

## Installation and navigation

Check the legal center from sign-in, invitation and account settings. Verify data export, session revocation and the source download. Check the install guide for Android, iOS and desktop at narrow and wide sizes, including operation without JavaScript. In standalone mode and in the native client, verify installation choices are hidden. Test the presence and absence of a correctly signed Android download with matching source and hashes.

Interrupt a live station by disabling both network transports. Restore one and test retries even if no online event fires. Stop and switch stations during retries. Check Back with a dialog, the expanded player, search results and the root screen. Verify the account sign-out action stops playback.

## Android playback

Run the [native checks](../android/README.md#audio-and-reconnection-checks) and test on a phone.

1. With Android 1.0.1, play a permitted online iVoox episode. Verify the Android indicator. Read mail in another app and lock the phone for at least two minutes. Confirm progress, notification controls and a deliberate pause.
2. Check notification ducking and temporary audio focus loss. Pause during an interruption and verify that playback stays paused. Repeat with disconnected headphones, a timer and permanent focus loss. Check the diagnostic code before pressing Play.
3. Repeat with another publisher, a supported offline episode, a playlist and live radio. Check position, seek, speed, app switching, Back and sign-out. Verify the regular browser and PWA retain browser media controls.

## Personalized Home preview

Using fictional accounts and permitted sources, verify that Home is the initial tab, module ordering and visibility persist per account, and the navigation shortcuts, return-to-top button and sign-out work at narrow mobile widths. Check all subscriptions are visited for new episodes, including a collection larger than eight, and blocked/failed sources do not prevent other results. Check that the progress bar uses actual or supplied duration, never invented duration. Confirm history is not recorded before activation, explicit opt-out is retained, clear/export work, duplicate events do not inflate totals, and 7/30-day totals, rankings and Others reconcile. Check on a real device with screen locked; background timing is approximate. Test the GitHub link and APK authentication without changing the existing Android package.

## 1.2.0 regression checks

Test two isolated accounts, folder assignment and deletion, multiple episode state saves arriving out of order, manual states without history consent, progress and history erasure, and a sequential cross-show queue. Check the compact episode header and long player titles at narrow widths. Test Home suggestions with the installed catalog, no FTS5, cursor paging, exclusions and changing filters. For Android 1.0.2, compile and run ListeningClockTest, then verify real background playback and statistics with the screen locked, pauses, buffering, seek, track change and consent changes; a successful unit test is not a device validation.

## Android update notice (1.2.0)

The maintainer validated the DEV build on a phone against MAMP. Before production confirmation, verify the old official APK shows the new version, the new APK does not, browsers and DEV builds do not show misleading notices, unavailable or mismatched release files suppress the notice, and downloads still require authentication. Test the original signing certificate and app-link association before and after deployment.

## 1.3.0 regression checks

Use fictional accounts. Confirm HTTPS normalization for eligible legacy RSS audio URLs without bypassing restrictions; retain episode identities and provider boundaries. Preview and import nested OPML, duplicate feeds, malformed XML and blocked sources; export and reimport without changing existing subscriptions. Verify authenticated POST and CSRF requirements. Validate statistics arithmetic, retention choices, no resurrection of expired data, CSV totals, history erasure, hourly data coverage and automatic completion counts. Check the narrow-screen dashboard, calendar, account OPML and retention controls. Keep the existing Android release and catalog unchanged.

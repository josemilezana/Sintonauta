# Privacy

The operator controls accounts, sign-in sessions, invitation and recovery records, library state, recent position, external provider decisions and security limits. The client also holds local playback settings and optional offline audio. Clients contact publishers directly. Hosting and email providers may process network logs, links and addresses. Review the nine Spanish in-app notices and configure actual controller information. Check the necessity of each persistent store and the conditions for any optional tracking before activating it. No first-party advertising analytics are bundled.

External artwork is enabled by default for authenticated listeners. Users can opt out in account settings. The image host receives network and browser data, including IP address. Podcast artwork uses normal browser image caching and third-party cookie settings. Redirects can reach other hosts. iVoox requires prior approval. No tracking identifier is added by the client.

## Personalized Home (1.1.0-dev5)

Home preferences (module order and visibility) are stored with the account. Listening history and personal statistics are disabled until the listener confirms activation. The app suggests enabling them when no choice exists and respects prior decisions. When enabled, the server records station and episode identifiers, titles, show names, approximate playback time and recent listening activity. Daily summaries and up to 50 recent items are retained for 30 days; cleanup occurs during authenticated service activity. Older unclassified listening time remains in the aggregate. Disabling recording stops new entries; use the account's history-erasure control to remove prior entries. The account export includes Home data. Backups have their separate operator-defined retention. Recommendations use the local catalog and subscription/filter information, without a third-party analytics or AI service. The new-episodes module checks subscribed feeds with existing content and connection permissions, and stops starting checks when hidden. Publishers may see server-side feed requests and device-side artwork or playback requests as described above.

## Podcast organization and progress (1.2.0)

Personal folders, assignments, Listen later entries and manual episode states are stored as requested account features. Automatic per-episode states and progress require the existing listening-history opt-in; automatic records and progress expire after up to 30 days with activity-driven cleanup. Manual states remain until changed or cleared, subject to the 4,000-entry limit. Account export includes these data and clearing listening history removes episode states and progress. Folder assignments and queue entries are account collections, not a listening log. No external analytics provider is added. For phone playback the Android clock reports cumulative playback time to the trusted web page. Android Auto retrieves the authenticated account collection and synchronizes the last listening point and opted-in listening time directly with the instance; no third-party analytics or persistent native analytics storage is used. Pending intervals may be lost if the process stops offline.

Android update checks fetch only availability and public version metadata from this installation. The installed version is compared locally; no external analytics or device identifier is sent by this check. APK and corresponding source downloads continue to require authentication.

## Listening statistics and OPML (1.3.0)

The detailed listening history, per-hour measures and automatically recorded episode progress retain the existing maximum of 30 days, subject to activity-driven cleanup. Listening-history recording requires the existing voluntary activation. Listeners can separately choose to retain daily radio and podcast durations (without titles, episode identifiers, hourly breakdowns or station identifiers) for 365 days or until erased; 30 days remains the default. The longer setting never restores already-expired data. CSV export includes daily aggregate durations, not account identifiers. The history-erasure control and account export cover the new hourly measures and historical totals. Disabling recording stops collection but does not erase existing data. The historical totals are stored in the account's own data, never in an external analytics service.

OPML export contains subscription names and RSS addresses, which can include private feed identifiers. Store exports securely. Imports are previewed locally by the instance before explicit confirmation; duplicates and restricted feeds are skipped. The preview does not fetch submitted feeds. OPML does not include listening history, folders, playlists or progress.


## Android Auto consolidation (1.3.2)

Voice media searches are sent to the authenticated instance in POST bodies and matched against the listener’s personal stations and subscriptions, including cached recent episodes. The client does not log the search. Frequent-station quick access uses only the listener’s own history when enabled. Pending position and opted-in statistics can retry while the app process remains alive; no new native persistent storage or external analytics are introduced. Existing consent and history-clear rules remain in force.

## Optional podcast sources

Opening Apple Podcasts or Fyyd requests charts for the selected market, category or language. Submitted searches reach the chosen directory through the server. Feed name searches use Feedly. The optional Google link sends the query directly from the browser when clicked. Previewing a page or feed contacts its provider. Results may be cached temporarily. Subscription records retain feed URLs and source information. External artwork can disclose the device IP address.

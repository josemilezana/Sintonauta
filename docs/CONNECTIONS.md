# Network connections

The operator selects a server. Different actions involve different services.

| Action | Request destination | Stored data |
| --- | --- | --- |
| Find podcasts | The server queries its local Podcast Index copy. | Imported catalog and per-account search preferences. |
| Additional podcast sources | Opening Apple Podcasts or Fyyd requests charts for the selected market, category or language. Submitted searches reach the chosen directory through the server. Feed name searches use Feedly. The optional Google link sends the query directly from the browser when clicked. Previewing a page or feed contacts its provider. Results may be cached temporarily. Subscription records retain feed URLs and source information. External artwork can disclose the device IP address. | Temporary results and saved subscriptions. |
| Check episodes or updates | The server may fetch publisher RSS feeds and inspect headers to identify previews. | Cached metadata including titles, descriptions, dates and links. |
| Load artwork | The browser can follow redirects and send provider cookies subject to its settings. External covers can be disabled. | Browser-managed cache. |
| Stream radio or podcasts | The device contacts the stream provider, which may receive IP and technical data. | Listening state and resume position may be saved to the account. |
| Save an eligible episode | Downloads start disabled. For authorized sources the browser requests the publisher's file directly. The server may sign a metadata reference. | Audio stays in device storage, outside server backups. |
| Search stations | The server can query Radio Browser. | Cached directory information and saved stations. |
| Open the weekly iVoox chart | The external site opens on request without passing the local search. | The destination's privacy terms apply. |

## iVoox

Review or withdraw permission in the account privacy settings. Local search and other providers work without it. With permission, you can stream eligible episodes, add them to lists and resume playback. Recognized iVoox episodes remain online only.

Sintonauta checks podcast metadata, known feed and audio domains and, when saving, the final URL exposed by the browser. Requests can begin before a redirect is reported. Unrecognized domains, intermediate redirects and incomplete metadata can limit detection. The application cannot control browser buffers or external tools.

Recognized iVoox copies from older versions are excluded from offline playback. Remove them from the downloads screen. After updating, connect each device and close old tabs to refresh the application.

## Web and Android

When reconnecting a station, the web app may request the site's own icon without cookies to test connectivity. A suspended browser may defer retries. Streaming can resume on mobile data. Use Stop to cancel.

Android 1.0.1 opens the site's interface and streams directly from HTTPS sources without sending site cookies to those sources. The system can display show and episode names on the lock screen. External links open separately. The app has its own session, preferences and local downloads.

## Before sharing

Check operator contact details, retention, privacy notices and access to corresponding source. Respect publisher restrictions, advertisements and original links. Keep private feed links and third-party catalogs out of the software distribution.

[Privacy](../PRIVACY.md) · [Content policy](../CONTENT_POLICY.md) · [Licensing](../LICENSING.md) · [Dependencies](../THIRD_PARTY_LICENSES.md) · [iVoox terms](https://legal.ivoox.com/)


Home checks subscribed podcast feeds through the existing authenticated endpoints, with limited concurrency and the same provider policies. Recommendations query the local catalog. Optional personal listening history is sent only to the same Sintonauta instance for storage with the account; no additional analytics provider is involved.

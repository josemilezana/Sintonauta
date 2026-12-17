# Android Auto DEV2 — experimental only

This build keeps the production app and website unchanged. The separate debug
application ID is `org.sintonauta.autotest.dev103b`. Install the authenticated
`car-dev.php` bridge only on the local Sintonauta 1.3.0 test instance using the
artifact's checksummed installer.

- Browse personal radio stations and subscribed podcasts, open the last
  unfinished account listening point, and browse the existing ordered queue.
- The media browser's single session delegates podcast playback to the existing
  native spoken-audio service. The queue advances in order without removing
  entries; station and podcast playback remain mutually exclusive.
- Audio is resolved against the original source at selection time. No merged
  catalog, audio proxy, download, or new data store is introduced.
- Car jobs use the existing server-side progress and statistics handlers,
  including consent, history-clear protection, and event-ID deduplication.
  Uploads are best effort and pending data are memory-only; they may be lost
  if the device or process stops offline. Playback initiated in the phone
  WebView keeps its separate existing accounting path.
- Artwork is small and bounded, with a generic fallback. Android Auto only;
  Android Automotive OS is not claimed. No cookies are sent to external images.
- This is not a release or a Google Play certification. Real DHU and vehicle
  testing, account switching, focus changes, privacy revocation, progress, and
  recorded statistics must be checked before merging or releasing.

The test installer creates one file on MAMP, refuses to overwrite a different
existing bridge, and requires the original application interfaces. After
testing, remove the bridge only if unchanged and uninstall only the DEV2
application. Do not remove the production APK.

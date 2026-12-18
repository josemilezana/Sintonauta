# Android Auto 1.0.4 DEV1 — consolidation test

This is an isolated development branch based on the verified 1.3.1 production source.
It must not be used as an official release or deployed to production. The development
client targets the test endpoint car-dev104.php and is installed alongside the official
client. Use a user-controlled HTTPS MAMP instance, open the client and sign in first.

## New capabilities

- Android Auto root: Resume, personal dial, new episodes, subscriptions, Listen later,
  quick access (most listened stations and episode favourites). Quick radio ranking
  respects the history setting. Feed identities and permissions remain independent.
- Voice media search and browsable search: Spanish/English basic command normalization;
  unique good matches only, no arbitrary playback on ambiguity. Queries are limited
  to personal stations, subscribed podcast names and recent cached episode titles.
  Queries are sent as authenticated POST bodies and not logged by the client.
  Exact cold podcast name: try only that feed. Empty explicit Play resumes a saved
  episode or selects a habitual/first personal station; no autoplay upon connection.
- New episodes: up to 25 dated publications from existing RSS caches, using current
  source permissions. Bounded coverage (up to 150 subscriptions and 2.5 seconds,
  caches up to 7 days old); if empty/incomplete, open Home on the phone to refresh.
  This deliberately avoids a fan-out of network requests from the vehicle.
- Steering wheel media callbacks: next/previous cycle through permitted personal
  stations, or move within the Listen later queue; for a single podcast episode
  next/previous seek 30 seconds. Hardware behavior depends on the head unit.
- Sync: retries with bounded backoff (3, 10, 30, 60, then 90 seconds), closed job
  retention for up to 30 minutes while the process lives (max 12 jobs), consistent
  batch event IDs, immediate pending position flush after an in-flight acknowledgement,
  bounded accumulated listening and rejection after auth/consent/history changes.
  The server retains its existing timestamp ordering and deduplication semantics.
  No pending data or credentials are persisted outside the existing session;
  process death or long offline periods can still lose unsent intervals.

## Test while stationary

1. Install the separate DEV APK and the additional PHP file in local MAMP. Open
   the DEV app, set the private trusted HTTPS MAMP URL, sign in, and open Home to
   warm the podcast cache. Start the DHU or connect to a parked vehicle.
2. Browse personal radio, subscriptions, Resume, queue, News, quick habitual
   stations and favourites. Test a new episode; deny iVoox and external covers,
   check that restrictions remain in force. Empty library and disabled history
   must not expose another account's data.
3. Test voice with an exact station name, an exact subscribed podcast name,
   a resume request, an ambiguous request and a nonexistent name. Some DHU
   versions cannot emulate Google Assistant fully; validate this on a real vehicle.
4. Test playback, pause/resume, next/previous on the steering wheel with radio
   and with the queue; seek 30 seconds with a standalone episode. Radio cycles
   in personal dial order; queue does not wrap at either end.
5. Interrupt connectivity for two minutes during continued radio or podcast
   playback, select/pause/stop before connection returns, then restore coverage.
   Compare progress and listened seconds in Home. Time should only advance
   while actually playing. Verify no duplicate totals on retransmission.
6. Disable history or clear history on another signed-in device during an
   interruption, reconnect; old statistics must not reappear. Sign out while
   pending and sign in as another test account to verify isolation.
7. Test a call/audio focus interruption, unplugging and reconnecting Android Auto,
   switching to another media app, locking the phone and vehicle restart.
   Do not claim real-vehicle validation until these checks have been performed.

No Google Play qualification, certification, or official APK update is implied.

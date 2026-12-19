# Sintonauta for Android · 1.0.4

This optional client opens your Sintonauta site in a dedicated window without an address bar. It requires Android 7 or later, an up-to-date Android System WebView and a site at the root of an HTTPS domain you control on the default port. The companion web release is 1.3.2. Android uses its own version numbers. For a browser installation, follow the [web app guide](../docs/INSTALLATION.md#install-the-web-app).

## Build for your domain

Work in a separate copy. The tested toolchain uses JDK 21, Android SDK 36, Build Tools 36.0.0, Gradle 8.13 and Android Gradle Plugin 8.11.1. Set `JAVA_HOME` and `ANDROID_HOME`. From this directory, replace the example domain and application ID below. Use a lowercase hostname without a scheme, port or path.

```sh
gradle -PsintonautaHost=radio.example.org -PsintonautaId=org.example.miradio \
  :app:assembleOficialRelease :app:assemblePruebaRelease
```

The distribution variant keeps your application ID. The test variant adds `.dev104` for side-by-side testing and accepts a trusted HTTPS installation URL on first launch. Use `:app:assemblePruebaDebug` for a debug-signed test APK. The official release output is unsigned and must be signed privately. Sign privately. For updates keep the distribution ID and certificate, and increment the version code. Check the package, version, host and signature before distribution.

Supply corresponding source, build settings, notices and licenses. Keep private keys, passwords and backups off the server and out of Git. [Offer the APK to authenticated users](../docs/INSTALLATION.md#optional-android-download).

## Playback and navigation

- `RadioActivity` accepts playback commands only from the main document of the configured origin. External links open outside the client.
- `RadioService` uses Media3 for HTTPS stations, observes network changes and retries in the background. Stop, sign-out, playback of another source or task removal ends the stream. Android may defer or interrupt the service.
- `PodcastService` handles HTTPS episodes and Android pause, resume and seek controls. `EpisodePlan` keeps timer deadlines and network retry state. Streaming can consume mobile data.
- The web view manages queues, iVoox permission and position sync. `LocalEpisode` reads supported downloads from IndexedDB in chunks. When the view is suspended, reading local audio, switching episodes and syncing progress can be delayed. Each variant and browser has separate storage.
- A notification that allows ducking reduces volume while playback continues. After a temporary loss of audio focus, playback resumes unless paused manually, the headphones are disconnected or the timer ends. After permanent focus loss, press Play.
- Back dismisses a dialog, minimizes the player or returns to the previous view. At the root it sends the app to the background.

## Playback diagnostics

The Android label under an episode title confirms native playback. Check the code before resuming. Reasons stay in memory. The test variant displays a notice on return.

| Code | Event |
| --- | --- |
| P1 | Pause from the web interface |
| P2 | System or headset control |
| P3 | Another source took audio focus |
| P4 | Audio output disconnected |
| P5 | Sleep timer expired |
| P6 | Unexpected player pause |
| P7 | Temporary focus loss |
| P8 | Audio focus request denied |
| E1 | Playback error in the test variant |

## Audio and reconnection checks

```sh
mkdir -p build/check
src=app/src/main/java/org/sintonauta/client
javac -d build/check "$src/LivePlan.java" "$src/EpisodePlan.java" "$src/EpisodeFocus.java" "$src/ListeningClock.java" tests/*Test.java
java -cp build/check org.sintonauta.client.EpisodePlanTest
java -cp build/check org.sintonauta.client.EpisodeFocusTest
java -cp build/check org.sintonauta.client.LivePlanTest
java -cp build/check org.sintonauta.client.ListeningClockTest
```

Complete the [phone checks](../docs/TESTING.md#android-playback). See [LICENSE](LICENSE), [Apache-2.0.txt](Apache-2.0.txt) and the [dependency tree](DEPENDENCIES.txt).

## Background listening statistics

The native clock counts Media3 isPlaying intervals using elapsedRealtime and reports cumulative totals to the trusted web view. The web client records them only with listening history enabled. Phone playback uses the trusted web view for synchronization. Android Auto queries the authenticated instance and synchronizes its progress and opted-in listening statistics directly, using the existing account handlers. No external analytics or persistent native analytics storage is added. Pending totals can be lost when navigating or closing the process. The DEV APK was compiled and tested on the maintainer’s phone against local MAMP. The official unsigned APK was built from source commit `2687f6e688a4d327e5bff4305a28f08099a3ac9e` (build run 49502869037, using the alternate official Maven Central endpoint); the maintainer signed it with the original certificate and confirmed the hosted deployment. Independent operators must sign and validate their own builds before replacing 1.0.1. The native version is reported to the trusted web page for update notices.


## Android Auto preview

Open and sign in to Sintonauta on the phone first. The car media app lists your stations, podcasts, unfinished episode, queue, new episodes from cached subscriptions, habitual stations and favourite episodes. Voice media searches match your own library and dial; ambiguous requests do not start an arbitrary item. Next/previous media controls cycle through personal stations, navigate the queue or seek by 30 seconds in a standalone episode. Playback uses the original source; offline audio is not offered through the car interface. The optional thumbnails are fetched without blocking navigation. The 1.0.4 DEV build was validated in the desktop head unit; real vehicles, Android Automotive OS and Google Play certification have not been validated. For a manually installed media app, Android Auto developer settings may require allowing unknown sources. Configure while parked. See the [Android Auto testing instructions](https://developer.android.com/training/cars/testing). Pending progress and statistics retry with bounded backoff while the process remains alive. Pending data are kept only in memory and may be lost after process death or long offline periods.

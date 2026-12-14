# Changelog

## 1.0.4 · December 14, 2026

First release in this repository. The web interface remains in Spanish. The Android client has its own version, 1.0.1.

- Load podcast and episode covers directly in the browser. Refresh saved cover references from the local catalog and reuse artwork from existing RSS checks. If an episode image fails, try the other published images and then the show cover.
- Add an in-app legal center, operator settings, privacy controls, a JSON export, account corrections, history clearing, session management and account deletion requests.
- Require an invitation for registration after the first administrator. Remove anonymous guest access. Existing listeners retain their accounts, collections and preferences.
- Keep provider-specific download rules, iVoox consent and content blocks separate from catalog imports. Only enable offline storage for verified sources.
- Provide web source downloads and support authenticated Android package and source downloads. Each operator configures and signs the Android app for their own domain.

See the [installation guide](docs/INSTALLATION.md), [operator guide](OPERATOR.md) and [maintenance guide](docs/MAINTENANCE.md).

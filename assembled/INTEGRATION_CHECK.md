# TGParty source layout and integration check

- Flutter application: `assembled/mobile/`
- Laravel API server: `assembled/server/`
- Original ZIP archives remain unchanged at the repository root.
- App routing is assembled through `lib/src/app_modules.dart` and the existing feature modules.
- The app builds its API URL from `API_BASE_URL` and appends `/api` in `lib/src/core/constants/end_points.dart`.
- Laravel API routes are in `routes/api.php`; browser origins are controlled by `CORS_ALLOWED_ORIGINS` in `config/cors.php`.

## Important: deployment URL still required

The app archive intentionally has no production API host. The server host must be deployed first, then supplied at Android build time as `--dart-define=API_BASE_URL=https://YOUR-SERVER-HOST` (without `/api`, because the app appends it). Configure the same app origin in the server's `CORS_ALLOWED_ORIGINS`. Until those real host values are supplied, this verifies source-level wiring only, not a live network connection.

This workflow only unpacks and checks sources; it does not build an APK.

# EchoLoop Partner Portal (Phase 1)

PHP-rendered, responsive Audio Partner portal with a MySQL-backed account system, wallet, payout requests, support tickets, admin-managed GPS routes, route-targeted campaigns, and a locked music/ad player.

## Run locally with XAMPP

1. Start Apache and MySQL.
2. Import `schema.sql` in phpMyAdmin (or run it with the MySQL client). It creates the `uniks` database and demo content.
3. If needed, set `DB_HOST`, `DB_NAME`, `DB_USER`, and `DB_PASS` in the PHP environment. Defaults are `127.0.0.1`, `uniks`, `root`, and an empty password.
4. Open `http://localhost/L4ites%20projects/Uniks/` (or configure an Apache virtual host pointing to this folder).

Demo sign-in: `partner@uniks.local` / `password`. Change the demo password before using the installation outside local development.

PHP requires PDO MySQL and Fileinfo. Seeded track and ad paths are placeholders under `uploads/`; add corresponding audio files to hear them. Public partner registration is disabled; authorized staff create partner accounts.

Paid campaign ad completion is recorded once per server-issued ad slot, with wallet credit and the paid-ad rotation count committed in one database transaction. This client-side audio experience is not a proof-of-play system; production ad billing should additionally verify playback through a trusted delivery/measurement service.


## Partner devices, routes, and campaign targeting

- Admins define and remove routes at `staff/routes.php`, with an ordered JSON array of `[latitude, longitude]` waypoints and a corridor radius.
- Advertisers create or retarget paid campaigns at `advertiser/campaigns.php`; an ad is eligible only on its targeted route.
- An audio partner selects an active route, grants location access, and sets up sound on first use. They can choose a speaker when the browser supports it, or use the device's normal speaker/headphones. Staff can reset a saved speaker.
- The app checks location immediately and every five minutes while route checking is active. It also gets a fresh location before an ad starts and completes. Playback is enabled only on the selected route, and pauses when a check shows the partner is outside it. Location data is checked against the route and is not stored.

### Existing database upgrade

For an existing database that already has `partner_devices` from migration 001, run `migrations/002_routes_and_audio_output.sql` once. For a fresh database, import `schema.sql`.

### Bluetooth limitations

Browsers do not provide a reliable Web API to open Bluetooth settings, pair a speaker, switch Bluetooth on, or prove that an output is Bluetooth. Pair speakers in the device's sound settings first. Where available, the app lets the partner select a speaker; otherwise it can play through the device's current speaker or headphones. The app cannot guarantee which physical speaker is connected. A partner can switch between the saved speaker and the device's normal sound output; staff can reset a saved speaker. On a phone, use HTTPS for location access when connecting over the local network. Browser and location checks are best-effort, can be spoofed, and are not proof of physical route operation.

### Browser requirements

Use a browser with location access, on `http://localhost` during local development or HTTPS in deployment. If the browser does not show a speaker picker, set the desired speaker as the device's normal audio output and choose “Use this device's speaker” in the app.


## Music library, partner submissions, and RM approval

For an existing database, back up the database and run `migrations/003_music_submission_review.sql` once after the earlier migrations. Fresh installations should import the updated `schema.sql`.

- Admins can upload a single track with metadata or upload up to 20 tracks in one batch. Bulk upload uses each filename as the track title and shared artist/genre/album metadata. Admin uploads are published to the shared music library immediately.
- Audio partners can submit single or multiple tracks from `partner/music.php`. Their submissions remain `pending` and are not playable until approved.
- Admins can review all partner submissions. Each partner can be assigned an `audio_partner_sales` user as their relationship manager (RM); that RM can review only their assigned partners' submissions at `staff/music.php`. Sales users who create a partner are automatically assigned as that partner's RM. Partners without an assigned RM are reviewed by Admin.
- Approved partner tracks become playable for that partner. Admin-uploaded shared tracks are visible to every audio partner.
- Music is stored in `uploads/music/` using randomized filenames. Direct web access is denied; authenticated playback/review goes through `api/stream_track.php`, including HTTP byte-range support.
- The uploader must confirm it owns or is authorized to submit the recording. This is a declaration, not an automated copyright check; staff should review rights and content before approval.

Supported extensions: MP3, WAV, OGG, M4A, AAC and FLAC. The application enforces 30 MB per file and 20 files per batch. For XAMPP bulk uploads, update the active `php.ini` and restart Apache. Suggested settings:

```ini
upload_max_filesize=30M
post_max_size=620M
max_file_uploads=20
max_execution_time=300
max_input_time=300
```

The browser player uses the protected stream endpoint for approved partner tracks and shared admin tracks. Pending partner submissions are never returned to the partner playback catalogue.

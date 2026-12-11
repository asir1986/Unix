# EchoLoop Partner Portal (Phase 1)

PHP-rendered, responsive Audio Partner portal with a MySQL-backed account system, wallet, payout requests, support tickets, and a locked music/ad player.

## Run locally with XAMPP

1. Start Apache and MySQL.
2. Import `schema.sql` in phpMyAdmin (or run it with the MySQL client). It creates the `uniks` database and demo content.
3. If needed, set `DB_HOST`, `DB_NAME`, `DB_USER`, and `DB_PASS` in the PHP environment. Defaults are `127.0.0.1`, `uniks`, `root`, and an empty password.
4. Open `http://localhost/L4ites%20projects/Uniks/` (or configure an Apache virtual host pointing to this folder).

Demo sign-in: `partner@uniks.local` / `password`. Change the demo password before using the installation outside local development.

PHP requires PDO MySQL; ticket uploads also use Fileinfo. The sample track and ad rows use placeholder paths under `uploads/`, so add corresponding audio files to hear the seeded playlist. Account registration is restricted to the `audio_partner` role; the other role dashboards are reserved for later phases.

Paid campaign ad completion is recorded once per server-issued ad slot, with wallet credit and the paid-ad rotation count committed in one database transaction. This client-side audio experience is not a proof-of-play system; production ad billing should additionally verify playback through a trusted delivery/measurement service.

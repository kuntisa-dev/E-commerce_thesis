# Phsar Norton service

Laravel 12 serves the marketplace API, private photos and the Filament moderation panel. Follow the [workspace setup](../README.md) for MySQL, PHP, Reverb and the Next.js client. Composer publishes Filament assets during installation.

## Sessions and moderation

Use the local account chooser on the website. Only the seeded demo identities can sign in. Both demo login and seeding are disabled outside local and test environments. The administrator uses a staff account with a separate administrator flag. Open the account menu and choose **Moderation** to review reports, remove listings, suspend or restore access and inspect the audit history. The panel shares the website session.

Browser requests use Sanctum with the session cookie and CSRF protection. The API routes live in [routes/api.php](routes/api.php) and run through the web middleware stack so direct photo requests are authenticated too. Mutations use the token issued by `/sanctum/csrf-cookie`. Private Reverb subscriptions use `POST /api/broadcasting/auth`. The `activity` event tells the recipient to refresh their data after a committed change. It carries no message or pickup content.

## Photos

Local uploads stay under `storage/app/private`. For R2, use a private bucket, set `FILESYSTEM_DISK=s3`, set `AWS_ENDPOINT` to the account's S3 endpoint and supply the bucket name and credentials in the environment. Use region `auto`. Moving existing objects between disks is a separate operation. Photo access always goes through an authenticated response with caching disabled.

Each listing accepts up to five JPEG, PNG or WebP images of up to 5 MiB each. Set PHP's `upload_max_filesize` to at least `5M` and `post_max_size` to at least `30M`. Sending new photos replaces the previous set. Omitting the field leaves the photos unchanged.

## Checks

Run `php artisan test` from this directory. PHPUnit forces an isolated SQLite database in memory and tests use temporary photo storage. Run `vendor/bin/pint --test` to check formatting. Confirm concurrent approvals separately on MySQL because SQLite does not provide row-level locking.

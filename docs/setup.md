# Setup

Run Clipton with Docker Compose and PostgreSQL 16, or use SQLite for local development. Each installation has one owner.

## Requirements

- Docker with Docker Compose v2 or later
- OpenSSL to generate the application key and database password
- Disk space for complete recordings, temporary files and vertical clips

## Quick Start

1. Save [docker-compose.example.yaml](../docker-compose.example.yaml) as `docker-compose.yaml` in an empty directory. It uses `ghcr.io/bartvantuijn/clipton:latest`. Replace `latest` with `0.1.0` to stay on the first prerelease.
2. If the package is private, sign in with `docker login ghcr.io` using an account with package access and a token with `read:packages`. Alternatively, build from source below.
3. Generate credentials once in that directory and start the services.

```bash
if [ ! -e .env ]; then
    (umask 077 && printf 'APP_KEY=base64:%s\nDB_PASSWORD=%s\n' "$(openssl rand -base64 32)" "$(openssl rand -hex 24)" > .env)
fi
docker compose pull
docker compose up -d
```

4. Open [Clipton](http://127.0.0.1:16688) and create the owner account before exposing the service. Registration closes after setup.
5. Enter your Twitch channel in Settings or import a recording from Streams. AI and YouTube are optional.

### Local development

#### A) With Docker (recommended)

In a fresh checkout, copy the example to `docker-compose.yaml`. Replace the Clipton service’s `image: ghcr.io/bartvantuijn/clipton:latest` line with `build: .`. Generate the credentials as above, then run `docker compose up -d --build` instead of pulling. Rebuild after source changes.

#### B) Without Docker

Use PHP 8.4 with SQLite, Composer 2, Node 24, FFmpeg, FFprobe and yt-dlp. In a separate fresh checkout, copy `.env.example` to `.env`, set `DB_CONNECTION=sqlite` and remove `DB_DATABASE`. Set `APP_URL=http://127.0.0.1:16688`.

```bash
composer install
php artisan key:generate
touch database/database.sqlite
php artisan migrate
npm ci
npm run build
php artisan serve --port=16688
```

Stop the Docker application first if using the same port. Tests use an isolated in-memory database.

Start the default worker, YouTube worker and scheduler in separate terminals.

```bash
php artisan queue:work
php artisan queue:work --queue=youtube --tries=1
php artisan schedule:work
```

## Configuration

### Twitch

Enter your own channel name in Settings and save. Docker includes yt-dlp. Native installations also need yt-dlp on the worker and scheduler PATH. No API key is required for public archives.

The scheduler checks every minute whether a scan is due. The first successful scan skips the current backlog. Every 15 minutes Clipton checks the 20 most recent archives and queues new broadcasts, skipping entries marked as live or processing. A channel change starts a fresh baseline. Clear the channel to stop future scans. Existing jobs and clips remain.

Enable archived broadcasts on Twitch. Private or restricted videos may be unavailable. Check Streams for download errors and retry once the archive is ready. Allow disk space for full broadcasts. By default, recordings stay on disk. The local upload size limit does not apply to Twitch downloads.

Open Streams to select an earlier broadcast from the last successful channel scan. Reanalyze searches for additional non-overlapping moments, retaining earlier files and decisions. Previously analyzed moments count against the same AI budget. If the original is gone, Clipton can fetch an available Twitch recording again.

### Storage

Streams and Queue load thumbnails as you scroll. Clipton extracts a frame locally from each clip on first view, including clips created before the upgrade. The private JPEG stays alongside its clip until that clip is removed. No reanalysis or API call is needed.

Settings → Storage controls originals, pending clips, rejected clips and published files separately. The default is Always. Selecting 7, 30 or 90 days enables hourly cleanup for that category, including existing files. Age is measured from the last recording processing or clip state change. Approved clips awaiting upload are protected. Removed media cannot be restored by changing the setting. Decisions and historical statistics stay in the database.

### Highlight analysis

Local detection works without a key. The detector compares sound levels and frame changes with a rolling baseline. It also checks for reactions up to two seconds after a visual event.

To enable AI, open Settings and enter an OpenAI API key, select Analyze new recordings and save. Use a model that supports images and structured outputs in the Responses API. The initial model is gpt-4o-mini. Change the title language to Dutch for Dutch titles and explanations. The encrypted key depends on your installation's APP_KEY. Leave the key blank to retain it or use Remove API key to disable analysis and erase it.

Each candidate uses one request with three reduced JPEG frames from the original recording. Frames can include faces, messages or overlays. Clipton requests low detail and sets store to false. Review [OpenAI data controls](https://developers.openai.com/api/docs/guides/your-data) before enabling this feature. API charges apply. Clipton sends no audio or full video to OpenAI.

The default request limit is 12 per recording. With 10 clip slots, up to 12 candidates compete for those slots. Unassessed moments rank like a score of 3 out of 5. Ties follow local order. A failed request stops further analysis for that recording. The selected moments are saved before rendering so retries preserve the selection and edited titles.

Automatic selects a profile for each moment from the visible scene. General covers unfamiliar games. Rocket League values saves and goals equally. Racing and Shooter favor short events. Strategy and Creative allow wider context for slower changes. These profiles guide frame timing and assessment. They cannot recover moments missed by local detection.

Review shows scores and profiles. Streams shows reasons and request counts. Ratings help prioritize playback and never approve clips.

### Review

Review shows the full pending count. More clips load automatically as you swipe. Swipe vertically to browse, left to reject or right to approve. Tap the video to pause, use Unmute once to keep sound on as you swipe and tap the title to edit it. Desktop users can use the left and right arrow keys.

Undo restores the latest decision in the current page. Open Queue to download clips or restore older decisions from Approved or Rejected. Only approved clips are eligible for manual or scheduled YouTube uploads. Queue estimates each upload time in your account time zone and shows when the last eligible clip will go out. Reload after changing the schedule.

## YouTube

Uploads are disabled by default. In this mode OAuth requests read-only access for statistics. Use a separate Google project for testing. Only when ready to publish, set YOUTUBE_UPLOADS_ENABLED=true in the Compose environment, recreate the app container and reconnect Google to grant upload access.

1. Enable YouTube Data API v3 in your own Google Cloud project. Configure the OAuth consent screen and add your account as a test user if needed.
2. Create a Web application OAuth client. Register the exact callback shown under Settings → YouTube. Set APP_URL to the browser origin without a trailing slash and recreate the container if the origin changes.
3. Enter the client ID and secret, sign in with Google and grant upload and read access. Verify the channel shown on return. Credentials are encrypted with APP_KEY. A reconnect turns off scheduling.
4. Save visibility, audience, description and daily times. Defaults are private, not made for kids, Gaming and 12:00,18:00 in the owner's time zone. Review these settings before the first upload.
5. Approve a clip, save any title edits and use Upload now in Queue for a private test. Check the result in YouTube Studio. Enable automatic uploads only after stopping any other scheduler that uses the same content.

### Daily uploads

The scheduler checks every minute. Each local time has a 15-minute window. The oldest eligible approval is reserved first. A repeated local time during a daylight saving transition has only one reservation. Manual uploads do not consume scheduled slots. Uploads use the settings saved at reservation time. Disabling the schedule does not cancel an upload already in progress.

The YouTube worker is separate from the video processor. For native development run an additional terminal with `php artisan queue:work --queue=youtube --tries=1`. Docker includes both workers.

### History and recovery

Stats shows channel totals, tracked videos and a leaderboard. Queue → Published lists attempts, video links and visibility. Refresh statistics retrieves channel totals and video metrics in batches of 50. Deleting a local recording preserves publication history. Duplicate detection uses the Twitch VOD ID or local source fingerprint and exact start time. Older local imports without fingerprints use the stored source path. Edited copies, shifted timestamps and uploads from other installations may not match. For a one-time migration from Shorts, connect the correct YouTube channel and pipe the publication register into the container. Preview first, then apply.

```bash
docker compose exec -T clipton php artisan clipton:import-publications < published.json
docker compose exec -T clipton php artisan clipton:import-publications --apply < published.json
```

Only videos verified on the connected channel are added. Duplicate IDs count once and retain their original source offsets. The import never queues uploads or creates review clips. Repeating the import skips existing IDs. Before switching schedulers, resolve any uncertain uploads separately.

If an upload needs inspection, scheduling pauses for that channel. Check the existing resumable session using Check or link upload. If the video is already in YouTube Studio, enter its video ID to associate it with the original clip. Only retry after verifying that no copy exists. A manual retry uses the current visibility, description and audience. Reconnect the original channel first if access expired.

Disconnect removes the credentials locally and requests revocation at Google. See [Google web server OAuth](https://developers.google.com/identity/protocols/oauth2/web-server) and [YouTube resumable uploads](https://developers.google.com/youtube/v3/guides/using_resumable_upload_protocol).

The local Docker port only accepts loopback connections. To test on a phone, use a trusted HTTPS reverse proxy with APP_URL set to its origin, or use your existing private tunnel. Complete owner setup first.

## Local recordings

Open Streams, expand Import a local recording and select an MP4, MOV, MKV or WebM recording. Docker accepts up to 16 GiB per upload and the processor accepts one second to 24 hours of video. Leave space for the temporary upload, private copy and rendered clips. Check proxy body size and timeouts for large files.

Start with 20 seconds per clip, up to 10 clips and 90 seconds between start times. The worker checks audio levels and changes in brightness between small frames once per second against a rolling 16-second median. Simultaneous changes rank higher. A cut or volume increase can be a false positive. A quiet, static recording can return no clips. The first video and optional first audio track are used.

Clips never overlap within a recording. Short recordings use their available duration. The 1080 × 1920 output fits the full picture over a blurred background. Browser previews require sign-in.

Streams refreshes processing stages every five seconds while previews are paused. Failed recordings remain available for retry or deletion. A retry skips finished clips. Retention is opt-in. Deleting a recording in the dashboard also deletes its clips.

Docker includes FFmpeg and FFprobe. For native development, enable libx264 and AAC and adjust PHP upload limits.

The job timeout is six hours, with a 150-minute limit per media command. Keep DB_QUEUE_RETRY_AFTER above 21600 seconds. Processing time depends on CPU, resolution and recording length.

## Environment Variables

| Variable | Purpose |
| --- | --- |
| `APP_KEY` | Persistent encryption key for saved credentials and sessions. Back it up securely. |
| `DB_PASSWORD` | Shared by the app and PostgreSQL at first setup. Keep it unchanged on upgrades. |
| `APP_URL` | Browser origin without a trailing slash. Defaults to `http://127.0.0.1:16688`. |
| `YOUTUBE_UPLOADS_ENABLED` | Defaults to `false`. Set to `true` and reconnect Google to allow uploads. |

## Custom Domains and SSL

Complete owner setup locally. Point your HTTPS reverse proxy at `127.0.0.1:16688` on the same host. Set `APP_URL` in `.env`, run `docker compose up -d` and update the Google callback to match Settings. Allow large uploads if you import local recordings.

## Volumes

| Volume | Container path | Contents |
| --- | --- | --- |
| `clipton-data` | `/srv/www/storage/app` | Private originals and clips |
| `postgres-data` | `/var/lib/postgresql/data` | PostgreSQL data including decisions, queue and upload history |

Back up the media, a consistent database dump and `.env` together. Keep the Compose project name stable. Use `docker compose down` without `-v` to retain the volumes.

## Updating

Wait for active jobs to finish and take a backup. If using a fixed image version, update the tag first.

```bash
docker compose pull
docker compose up -d
docker compose logs --tail=50 clipton
```

The container runs migrations on startup. Check the review queue and publishing settings after updating. To roll back a schema change, restore the matching database and media backup with the previous image and original application key.

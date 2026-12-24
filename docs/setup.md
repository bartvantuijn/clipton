# Installation

## Docker

From a fresh checkout with Docker Compose and OpenSSL installed, run the following once.
Keep the generated environment file private and back it up with the volumes.

```bash
cp -n docker-compose.example.yaml docker-compose.yaml
if [ ! -e .env ]; then
    printf 'APP_KEY=base64:%s\nDB_PASSWORD=%s\n' "$(openssl rand -base64 32)" "$(openssl rand -hex 24)" > .env
fi
docker compose up -d --build
```

Open [Clipton](http://127.0.0.1:16688) and create the owner account. The first successful registration closes setup.
The default binding is loopback only. Complete setup before exposing the service. For a reverse proxy, set APP_URL to the external origin and use HTTPS.

Compose builds the image locally. Supervisor runs Caddy, PHP-FPM, the database queue worker and the scheduler. PostgreSQL 16 stores accounts and sessions in postgres-data. Application files live in clipton-data. Keep APP_KEY and DB_PASSWORD unchanged across upgrades.

Rebuild after pulling changes with `docker compose up -d --build`. Use `docker compose logs clipton` for startup diagnostics and `docker compose down` to stop without removing data.

## Local development

Use PHP 8.4 with SQLite, Composer 2 and Node 24. In a separate fresh checkout, copy .env.example to .env and set DB_CONNECTION to sqlite. Remove DB_DATABASE so Laravel uses database/database.sqlite.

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

## Twitch

Enter your own channel name in Settings and save. Docker includes yt-dlp. Native installations also need yt-dlp on the worker and scheduler PATH. No API key is required for public archives.

The scheduler checks every minute whether a scan is due. The first successful scan skips the current backlog. Every 15 minutes Clipton checks the 20 most recent archives and queues new broadcasts, skipping entries marked as live or processing. A channel change starts a fresh baseline. Clear the channel to stop future scans. Existing jobs and clips remain.

Enable archived broadcasts on Twitch. Private or restricted videos may be unavailable. Check Streams for download errors and retry once the archive is ready. Allow disk space for full broadcasts. By default, recordings stay on disk. The local upload size limit does not apply to Twitch downloads.

Open Streams to select an earlier broadcast from the last successful channel scan. Reanalyze searches for additional non-overlapping moments, retaining earlier files and decisions. Previously analyzed moments count against the same AI budget. If the original is gone, Clipton can fetch an available Twitch recording again.

## Storage

Settings → Storage controls originals, pending clips, rejected clips and published files separately. The default is Always. Selecting 7, 30 or 90 days enables hourly cleanup for that category, including existing files. Age is measured from the last recording processing or clip state change. Approved clips awaiting upload are protected. Removed media cannot be restored by changing the setting. Decisions and historical statistics stay in the database.

## Highlight analysis

Local detection works without a key. The detector compares sound levels and frame changes with a rolling baseline. It also checks for reactions up to two seconds after a visual event.

To enable AI, open Settings and enter an OpenAI API key, select Analyze new recordings and save. Use a model that supports images and structured outputs in the Responses API. The initial model is gpt-4o-mini. Change the title language to Dutch for Dutch titles and explanations. The encrypted key depends on your installation's APP_KEY. Leave the key blank to retain it or use Remove API key to disable analysis and erase it.

Each candidate uses one request with three reduced JPEG frames from the original recording. Frames can include faces, messages or overlays. Clipton requests low detail and sets store to false. Review [OpenAI data controls](https://developers.openai.com/api/docs/guides/your-data) before enabling this feature. API charges apply. Clipton sends no audio or full video to OpenAI.

The default request limit is 12 per recording. With 10 clip slots, up to 12 candidates compete for those slots. Unassessed moments rank like a score of 3 out of 5. Ties follow local order. A failed request stops further analysis for that recording. The selected moments are saved before rendering so retries preserve the selection and edited titles.

Automatic selects a profile for each moment from the visible scene. General covers unfamiliar games. Rocket League values saves and goals equally. Racing and Shooter favor short events. Strategy and Creative allow wider context for slower changes. These profiles guide frame timing and assessment. They cannot recover moments missed by local detection.

Review shows scores and profiles. Streams shows reasons and request counts. Ratings help prioritize playback and never approve clips.

## Review

Review opens on the home page with up to 30 pending clips. Swipe vertically to browse, left to reject or right to approve. Tap the video to pause, use Unmute for sound and tap the title to edit it. Desktop users can use the left and right arrow keys.

Undo restores the latest decision in the current page. Open Queue to download clips or restore older decisions from Approved or Rejected. Only approved clips are eligible for manual or scheduled YouTube uploads.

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

Docker includes FFmpeg, FFprobe, a worker and a scheduler. For native development, install FFmpeg with libx264 and AAC, adjust PHP upload limits and run these in separate terminals alongside the web server.

```bash
php artisan queue:work
php artisan schedule:work
```

The job timeout is six hours, with a 150-minute limit per media command. Keep DB_QUEUE_RETRY_AFTER above 21600 seconds. Processing time depends on CPU, resolution and recording length.

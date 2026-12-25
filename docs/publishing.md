# Publishing and recovery

Uploads are disabled by default. In this mode OAuth requests read-only access for statistics. Use a separate Google project for testing. Only when ready to publish, set YOUTUBE_UPLOADS_ENABLED=true in the Compose environment, recreate the app container and reconnect Google to grant upload access.

1. Enable YouTube Data API v3 in your own Google Cloud project. Configure the OAuth consent screen and add your account as a test user if needed.
2. Create a Web application OAuth client. Register the exact callback shown under Settings → YouTube. Set APP_URL to the browser origin without a trailing slash and recreate the container if the origin changes.
3. Enter the client ID and secret, sign in with Google and grant upload and read access. Verify the channel shown on return. Credentials are encrypted with APP_KEY. A reconnect turns off scheduling.
4. Save visibility, audience, description and daily times. Defaults are private, not made for kids, Gaming and 12:00,18:00 in the owner's time zone. Review these settings before the first upload.
5. Approve a clip, save any title edits and use Upload now in Queue for a private test. Check the result in YouTube Studio. Enable automatic uploads only after stopping any other scheduler that uses the same content.

## Daily uploads

The scheduler checks every minute. Each local time has a 15-minute window. The oldest eligible approval is reserved first. A repeated local time during a daylight saving transition has only one reservation. Manual uploads do not consume scheduled slots. Uploads use the settings saved at reservation time. Disabling the schedule does not cancel an upload already in progress.

The YouTube worker is separate from the video processor. For native development run an additional terminal with `php artisan queue:work --queue=youtube --tries=1`. Docker includes both workers.

## History and recovery

Stats shows channel totals, tracked videos and a leaderboard. Queue → Published lists attempts, video links and visibility. Refresh statistics retrieves channel totals and video metrics in batches of 50. Deleting a local recording preserves publication history. Duplicate detection uses the Twitch VOD ID or local source fingerprint and exact start time. Older local imports without fingerprints use the stored source path. Edited copies, shifted timestamps and uploads from other installations may not match. For a one-time migration from Shorts, connect the correct YouTube channel and pipe the publication register into the container. Preview first, then apply.

```bash
docker compose exec -T clipton php artisan clipton:import-publications < published.json
docker compose exec -T clipton php artisan clipton:import-publications --apply < published.json
```

Only videos verified on the connected channel are added. Duplicate IDs count once and retain their original source offsets. The import never queues uploads or creates review clips. Repeating the import skips existing IDs. Before switching schedulers, resolve any uncertain uploads separately.

If an upload needs inspection, scheduling pauses for that channel. Check the existing resumable session using Check or link upload. If the video is already in YouTube Studio, enter its video ID to associate it with the original clip. Only retry after verifying that no copy exists. A manual retry uses the current visibility, description and audience. Reconnect the original channel first if access expired.

Disconnect removes the credentials locally and requests revocation at Google. See [Google web server OAuth](https://developers.google.com/identity/protocols/oauth2/web-server) and [YouTube resumable uploads](https://developers.google.com/youtube/v3/guides/using_resumable_upload_protocol).

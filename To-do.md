# To-do

## Preparation

- [x] Create a standalone local repository and define project conventions.
- [x] Use Laravel, PostgreSQL, Supervisor and a database queue.
- [ ] Verify Twitch VOD access and download with fresh credentials.
- [ ] Verify YouTube OAuth refresh and private test upload with an authorized test channel.
- [ ] Choose a license before publishing.

## Foundation

- [x] Docker Compose, Vite, testing, formatting and release workflows.
- [x] Single-owner setup, authentication, dashboard and account settings.

## Video processing

- [x] Import a local recording and inspect it with FFprobe.
- [x] Detect highlights and render vertical clips with FFmpeg.
- [x] Report progress, retry failures and manage retention.

## Review

- [x] Swipe, approve, reject, undo, edit titles and download clips.
- [x] Keep decisions per source moment and skip previously rendered offsets on retry.

## Twitch and AI

- [x] Discover public Twitch VODs without importing the entire backlog.
- [x] Import earlier public archives by channel name and reanalyze without replacing existing clips.
- [x] Add optional OpenAI titles and scores with usage limits.
- [x] Add automatic, general, Rocket League, racing, shooter, strategy and creative profile selection.
- [ ] Compare automatic and fixed profiles on real broadcasts, including missed events and false positives.

## Publishing

- [x] Connect YouTube, schedule approved clips and reconcile uncertain uploads.
- [x] Sync publication history and statistics.
- [ ] Verify OAuth, private upload and metrics on the intended YouTube channel.

## Release and migration

- [ ] Test a clean installation and document provider setup.
- [ ] Run alongside Shorts with Clipton uploads disabled and compare the same VODs.
- [ ] Back up Shorts, reconcile publication history and switch off its scheduler before enabling Clipton uploads.
- [ ] Verify rollback, add screenshots and prepare the first release.

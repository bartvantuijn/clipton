# Setup

Self-host Clipton with [Docker](https://www.docker.com/) and PostgreSQL. The image includes FFmpeg, yt-dlp, the workers and the scheduler.

## Requirements

- Docker with Docker Compose
- OpenSSL and enough disk space for your recordings

## Quick Start

1. Save [docker-compose.example.yaml](../docker-compose.example.yaml) as `docker-compose.yaml` in an empty folder.
2. Run these commands in that folder to create your credentials and start Clipton.

```bash
(umask 077; set -C; printf 'APP_KEY=base64:%s\nDB_PASSWORD=%s\n' "$(openssl rand -base64 32)" "$(openssl rand -hex 24)" > .env)
docker compose up -d
```

3. Open [Clipton](http://127.0.0.1:16688) and create your owner account. Registration then closes.
4. Enter your channel in **Settings → Twitch** or upload a recording under **Streams**.

### Local development

<details>
<summary>Build from source</summary>

#### A) With Docker (recommended)

In a fresh checkout, follow Quick Start. Replace the Clipton service's `image` line with `build: .` before starting. Run `docker compose up -d --build` after changes.

#### B) Without Docker

Install PHP 8.4 with SQLite, Composer 2, Node 24, FFmpeg and yt-dlp. Copy `.env.example` to `.env`, set `DB_CONNECTION=sqlite` and remove `DB_DATABASE`.

```bash
composer install
php artisan key:generate
touch database/database.sqlite
php artisan migrate
npm ci
npm run build
php artisan serve --port=16688
```

Run each of these in a separate terminal.

```bash
php artisan queue:work
php artisan queue:work --queue=youtube --tries=1
php artisan schedule:work
```

</details>

## Configuration

### Twitch

Enable saved broadcasts on Twitch. Clipton checks for new public recordings every 15 minutes. To try an existing broadcast, choose **Streams → Import an earlier Twitch broadcast**.

### OpenAI (optional)

Local highlight detection works without a key. For titles and ranking, add your key in **Settings → Highlight analysis**. Each request sends three small frames to OpenAI and may incur costs.

### YouTube (optional)

1. Enable YouTube Data API v3 in Google Cloud. Create a web OAuth client with the callback URL shown in **Settings → YouTube**.
2. For uploads, add `YOUTUBE_UPLOADS_ENABLED=true` to `.env` and run `docker compose up -d`.
3. Connect or reconnect Google in Settings. Check your channel, visibility and daily times before enabling automatic uploads.

Only approved clips are eligible. See [publishing and recovery](publishing.md) for scheduling, migration and failed uploads.

## Environment Variables

| Variable | Purpose |
| --- | --- |
| `APP_KEY` | Encrypts saved credentials. Keep this key. |
| `DB_PASSWORD` | PostgreSQL password generated during setup. |
| `APP_URL` | Public origin, e.g. `https://clips.example.com`. |
| `YOUTUBE_UPLOADS_ENABLED` | Defaults to `false` for read-only access. |

## Custom Domains and SSL

For phone access, point an HTTPS reverse proxy on the same host at `127.0.0.1:16688`. Set `APP_URL` in `.env`, run `docker compose up -d` and update your Google callback.

## Volumes

- `clipton-data` stores recordings, clips and thumbnails. Manage retention in **Settings → Storage**.
- `postgres-data` stores accounts, decisions and publishing history.

## Updating

Let active jobs finish. Back up your media, database and `.env`, then run the following in the same folder.

```bash
docker compose pull
docker compose up -d
```

<p align="center">
    <img src="public/images/logo.svg" width="100" alt="Clipton Logo">
</p>

Clipton is a self-hosted [Laravel][laravel] application for turning Twitch streams into vertical clips for YouTube Shorts.

---

> Please note that **Clipton** is still under active development.

## Installation

See the [setup instructions][setup] to build Clipton with [Docker][docker] or run it locally.

## Stream highlights

Set your Twitch channel once to discover new public broadcasts automatically. Clipton processes recordings locally and presents vertical clips for mobile review. Swipe up to skip, right to approve or left to reject. You can also import a recording from Streams.

Optional OpenAI analysis sends three reduced frames per candidate for titles and ranking. Choose a game profile or let the model select one per moment. See [setup instructions][setup] for privacy and usage limits.

Connect your own YouTube channel to upload approved clips manually or at fixed daily times. Scheduling is off by default. Published clips retain their YouTube links and statistics. See the [roadmap][roadmap] for remaining release work.

---

### License

A license will be selected before public release.

### Contributing

Run the checks in [AGENTS.md](AGENTS.md) before submitting changes.

---

## Screenshots

Screenshots will follow once the review interface is available.

[laravel]: https://laravel.com
[docker]: https://www.docker.com
[setup]: docs/setup.md
[roadmap]: To-do.md

<p align="center">
    <img src="public/images/logo.svg" width="100" alt="Clipton Logo">
</p>

A self-hosted highlight editor built with [Laravel][laravel]. Turn Twitch broadcasts into vertical clips, review them on your phone and schedule approved clips for YouTube Shorts.

---

> Please note that **Clipton** is still under active development.

## Installation

See [setup instructions][setup] for how to self-host Clipton with [Docker][docker] or run it locally.

## Stream highlights

Set your Twitch channel once to discover new public broadcasts automatically. Clipton processes recordings locally and presents vertical clips for mobile review. Swipe up to skip, right to approve or left to reject. You can also import a recording from Streams.

Optional OpenAI analysis sends three reduced frames per candidate for titles and ranking. Choose a game profile or let the model select one per moment. See [setup instructions][setup] for privacy and usage limits.

Connect your own YouTube channel to upload approved clips manually or at fixed daily times. Scheduling is off by default. The queue shows the expected upload time for each clip and when your supply runs out. Track views, likes and comments after publication. See the [roadmap][roadmap] for remaining release work.

---

### License

A license will be selected before public release.

### Contributing

This project is under active development. Contributions are welcome. Run the checks in [AGENTS.md](AGENTS.md) before submitting changes.

---

## Screenshots

Screenshots use example data and gameplay from published Rocket League clips.

![Twitch recordings and clips awaiting review](screenshots/screenshot(1).jpg)
![YouTube publishing settings](screenshots/screenshot(2).jpg)
![Channel statistics and top Shorts](screenshots/screenshot.jpg)

[laravel]: https://laravel.com
[docker]: https://www.docker.com
[setup]: docs/setup.md
[roadmap]: To-do.md

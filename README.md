<p align="center">
    <img src="public/images/logo.svg" width="100" alt="Clipton Logo">
</p>

A self-hosted highlight editor built with [Laravel][laravel]. Turn Twitch broadcasts into vertical clips, review them on your phone and schedule approved clips for YouTube Shorts.

Playing on Xbox? Go live on Twitch in a couple of taps, then spend the evening swiping through your own highlights like Reels and pick the ones Clipton uploads to YouTube.

---

> Please note that **Clipton** is still under active development.

## Installation

See [setup instructions][setup] for how to self-host Clipton with [Docker][docker] or run it locally.

## Stream highlights

Set your Twitch channel once to discover new public broadcasts automatically. Clipton processes recordings locally and presents vertical clips for mobile review. You can also import a recording from Streams.

Optional OpenAI analysis sends three reduced frames per candidate for titles and ranking. Choose a game profile or let the model select one per moment. Set a request limit per recording in Settings.

Use **AI first** to review the highest scores first. Tap **Trim** to adjust the start and end by the second, preview the result and save. **Reset** and **Save clip** restore the original during review.

Connect your own YouTube channel to upload approved clips manually or at fixed daily times. Scheduling is off by default. The queue shows the expected upload time for each clip and the review feed shows how long your supply will last. Track views, likes and comments after publication. See the [roadmap][roadmap] for planned improvements.

---

### License

Clipton is licensed under the _Functional Source License, Version 1.1_. See the [full license][license] for permitted uses and restrictions on competing products and services.

### Contributing

This project is under active development. Contributions are welcome. Run the checks in [AGENTS.md](AGENTS.md) before submitting changes.

---

## Screenshots

Screenshots use example data and gameplay from published Rocket League clips.

### Swipe through your highlights

Browse clips full screen on your phone, just like Reels. Swipe **up** to skip a clip and keep it for later, **right** to approve or **left** to reject. Unmute once to keep sound on as you swipe.

<p align="center">
    <img src="screenshots/review-1.jpg" width="31%" alt="First highlight in the mobile review feed">
    <img src="screenshots/review-2.jpg" width="31%" alt="Second highlight after swiping up">
    <img src="screenshots/review-3.jpg" width="31%" alt="Swiping right to approve the second highlight">
</p>

### Streams, publishing and statistics

![Twitch recordings and clips awaiting review](screenshots/screenshot(1).jpg)
![YouTube publishing settings](screenshots/screenshot(2).jpg)
![Channel statistics and top Shorts](screenshots/screenshot.jpg)

[laravel]: https://laravel.com
[docker]: https://www.docker.com
[setup]: docs/setup.md
[roadmap]: To-do.md
[license]: LICENSE.md

# CLAUDE.md

## Project

Clipton is a self-hosted Laravel application for one streamer per installation. Keep review and publishing under the owner's control. Discuss significant product decisions with Bart in concise Dutch.

## Reference and conventions

- Follow VentonFM and Noton for structure, Docker, documentation, tests, Rector and Pint.
- Use Shorts as a behavioral reference. Keep personal defaults, private assets and deployment secrets out of Clipton.
- Prefer Laravel conventions, readable Eloquent queries, small controllers and Blade views. Explain meaningful processing steps in short English comments.
- Keep owner setup closed after installation. Keep credentials and video files private. Fake external services in tests.
- Use public npm and Packagist registries. Preserve existing .env values and never reset a persistent database for tests.

## Checks

```bash
composer cs
composer test
npm run build
```

## Git

- Only commit and push on explicit request. Use short imperative English subjects without prefixes.
- For each release, use the exact non-merge commit subjects in chronological order from git log --reverse --no-merges --format=%s previous-tag..new-tag. Preserve spelling and PR numbers.
- Prepend the version, GitHub compare link and YYYY-MM-DD date to CHANGELOG.md. Keep the newest release first. Do not invent entries.

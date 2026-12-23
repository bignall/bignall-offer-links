# Bignall Offer Links

**Website and guide: https://bignall.github.io/bignall-offer-links/**

A WordPress plugin that turns your affiliate offers into short, trackable links on your own site, such as `yoursite.com/go/ai-video-maker/`. Import offers from WarriorPlus, or paste links from any network. It was called Offer Link Cloaker before 0.7.0.

![The Offer Links screen: each link with its short address, shortcode, network and clicks](site/assets/img/links-list.png)

What it does, and how to use it, is in [readme.txt](readme.txt) and the [guide](https://bignall.github.io/bignall-offer-links/guide.html). `browser-extension/` is the [JVZoo extension](https://bignall.github.io/bignall-offer-links/extension.html) for Chrome, Edge and Brave.

## Build from source

```bash
composer install            # installs WP Foundation and prefixes it with Strauss
composer test               # runs the unit tests (PHPUnit)
bin/build-zip.sh            # writes dist/bignall-offer-links-<version>.zip
bin/build-extension-zip.sh  # writes the browser extension zip
```

To release, set `Version:` in `bignall-offer-links.php` and `Stable tag:` in `readme.txt`, add `release-notes/v<version>.md`, commit, and push the tag `v<version>`. GitHub builds both zips and publishes the release.

Built on [WP Foundation](https://bignall.github.io/wp-foundation/). GPL-2.0-or-later.

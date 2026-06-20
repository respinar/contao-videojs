# Contao Video.js Bundle

[![CI](https://github.com/respinar/contao-videojs/actions/workflows/ci.yml/badge.svg)](https://github.com/respinar/contao-videojs/actions/workflows/ci.yml)

A Contao 5 content element that plays local video and audio files with
[Video.js 10](https://videojs.org/).

## Requirements

- PHP 8.3+
- Contao 5.3+

## Installation

```bash
composer require respinar/contao-videojs
```

If you use the Contao Manager, search for `respinar/contao-videojs` and install it
from there.

Clear the application cache after installing:

```bash
vendor/bin/contao-console cache:clear
```

## Usage

1. In the Contao back end, create a new content element of type **Video.js Video/audio**
   (category: *Media*).
2. Select one or more video or audio files under **Source files**.
3. Optionally configure:
   - **Text tracks** (WebVTT captions/subtitles)
   - **Player options** (autoplay, loop, muted, controls, …)
   - **Player size** (sets the aspect ratio and maximum width), preload, start/stop time
   - **Poster image** (video only)
   - **Caption**

Multiple sources are rendered as `<source>` elements, so the browser picks the
first format it can play (e.g. MP4 and WebM). Video.js does not build a quality
menu from plain MP4 files; use an HLS/DASH stream for adaptive quality.

If **No controls** is selected, a bare `<video>`/`<audio>` element is rendered
without Video.js (no JavaScript is loaded).

## Frontend assets

The bundle ships self-contained Video.js 10 bundles under `public/videojs/` and
loads them once per page, only when a player with controls is rendered:

- `bundles/respinarcontaovideojs/videojs/global.css` (reserves the player's space before it upgrades)
- `bundles/respinarcontaovideojs/videojs/video-neutral.js` (video) or `audio-neutral.js` (audio)

Assets are registered through Contao's Twig document collectors (`stylesheets`
/ `body`), so they are not duplicated for every element. The scripts are
`type="module"` and receive a CSP nonce (`csp_nonce('script-src')`). Each
player script is a single file with no further static imports; the few runtime
chunks it lazy-loads (the WebVTT parser and the player-UI language files) must
sit next to it.

To rebuild the vendored Video.js files from npm:

```bash
npm install
# postinstall runs scripts/build-videojs.mjs, which bundles the entries from
# node_modules/@videojs/cdn into public/videojs/
```

The entries to bundle are listed in `scripts/build-videojs.mjs`; everything
else in the CDN package is not vendored. The `locales` list in the same file
controls which player-UI translations are shipped (the player lazy-loads the
chunk matching the page language; `en` is built in). Set it to `"*"` to ship
all languages.

## Template customization

The default template is `content_element/videojs.html.twig`.

Media data is available as `figure` (Contao convention). The previous `plyr`
alias has been removed.

Every player is a `<video-player>` / `<audio-player>` with the Neutral skin
around the native media element. Brand it with CSS custom properties:

```css
video-player,
audio-player {
    --media-accent-color: rebeccapurple;
}
```

To use another skin (e.g. the Default skin, `video.js` / `<video-skin>`), add
the entry (e.g. `video.js`) to the `entries` array in `scripts/build-videojs.mjs`
and run `npm run build` first, then copy the
template and override the asset paths:

```twig
{% set videojs_video_js_file = asset('bundles/respinarcontaovideojs/videojs/video.js') %}
{% set videojs_css_file = asset('bundles/respinarcontaovideojs/videojs/global.css') %}
```

## Migrating from respinar/contao-plyr

- Replace the package: `composer remove respinar/contao-plyr && composer require respinar/contao-videojs`.
- Run the Contao migrations (`contao:migrate`): existing `plyr` content elements
  are renamed to `videojs` automatically.
- Custom templates must be renamed from `plyr.html.twig` to `videojs.html.twig`.
  The `plyr` template variable, `data-plyr`, `size`-based quality switching and
  the `--plyr-*` CSS variables no longer exist.
- Plyr features without a Video.js equivalent (ads, persisted preferences,
  full-window fullscreen fallback) are not available; see the
  [Video.js migration guide](https://videojs.org/docs/framework/html/guides/migrate-from-plyr).

## Development

```bash
composer install
composer test
```

## License

MIT — see [LICENSE](LICENSE).

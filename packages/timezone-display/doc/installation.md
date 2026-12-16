# Installation

```sh
composer require phil/timezone-display
```

The package needs PHP 8.5 or later, with the `intl` extension.

Its two Stimulus controllers live in `assets/`, declared by `assets/package.json` as Symfony UX declares its own:
`local-time` and `browser-time-zone`, registered as `phil--timezone-display--local-time` and
`phil--timezone-display--browser-time-zone`. They need `@hotwired/stimulus` 3 and nothing else; the browser's `Intl`
does the formatting.

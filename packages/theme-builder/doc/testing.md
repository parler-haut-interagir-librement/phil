# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests/Unit tests/Integration tests/Functional
node --import ./tests/js/register.mjs --test 'tests/js/**/*.test.mjs'
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network, on the token sheets phil/ux-css
ships. `tests/Integration` generates palettes from colours all around the circle, light and dark, grey and vivid: none
breaks the contrast rule. `tests/Functional` opens the theme page in an application that imports the services, the routes
and the templates as [Theme page](page.md) says. The scripts are tested with Node.js.

`tests/Browser` drives the page in a headless Chrome 320 pixels wide, with symfony/panther, under a strict Content Security
Policy: the form without JavaScript, the sliders, the preview that follows them, its failures, and axe-core on what is
shown. From the monorepo:

```sh
vendor/bin/phpunit --configuration=phpunit.browser.dist.xml packages/theme-builder/tests/Browser
```

It is skipped without a chromedriver for the installed Chrome, and in part without the packages of the browser suite of
`phil/ux-kit-bundle` (`npm ci` in its `tests/Browser`).

Three fuzz targets, run by `phil-dev fuzz`, read any bytes: `color-input` as a typed colour, `dtcg-format` and
`shadcn-format` as a theme file. The colour or the theme is read, or refused with the exception of the package, nothing
else; a colour read is written as it reads again, and a theme read is one `theme()` takes back.

## Testing code that builds a theme

Build the theme on the token sheets of phil/ux-css and assert on what it found, rather than on the stylesheet only:

```php
$tokens = 'vendor/phil/ux-css/css/tokens/';
$theme = ThemeBuilder::fromFiles($tokens.'palette.css', $tokens.'colors.css')->brand('#f5c211');

self::assertFalse($theme->isAccessible());
self::assertStringContainsString('(light)', (string) $theme->violations[0]);
```

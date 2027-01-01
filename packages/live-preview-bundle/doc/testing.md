# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
node --import ./tests/js/register.mjs --test tests/js
```

| Suite | What it covers |
|---|---|
| `tests/Unit` | The input read as PHP reads a form, the access, the bounds, the checks, the panel, the configuration and the translations. |
| `tests/Functional` | The bundle in an application that edits articles with a form, an entity and voters: who may preview, with the right to edit and with the right to read, and that nothing is saved. The target of the [usage page](usage.md) runs as it is written. |
| `tests/js` | What the panel sends, how it reads the answers, why a preview is empty, and the way from the preview to the form. |
| `tests/Browser` | The panel in Chrome, with Turbo itself: the page replaced in place, the clicks, the scripts that do not run, the window, a frame the browser refuses, a session that ends, and axe-core in light, dark and forced colors. |

The browser suite needs a chromedriver, the npm packages of the browser suite of `phil/ux-kit-bundle`, and the Turbo of its
own lock file. It is skipped without them:

```sh
npm ci --ignore-scripts --prefix tests/Browser
vendor/bin/phpunit --no-configuration tests/Browser
```

`PHIL_TURBO_JS` names another build to try, 8.0.13 or later, as a module: the one AssetMapper downloads to
`assets/vendor/@hotwired/turbo/`, for example.

The suite passes with Turbo 8.0.23 in Chrome. The preview, the clicks, the window and the refused frames were tried once
in Firefox 162, without a suite. Safari is not tried yet. No test needs a database server.

## Testing an application

Test each `PreviewTarget` for what it must not do: render an article with an input, call `flush()`, and read the article
again from the database. Then ask for its preview as someone who may not edit it: the answer is `404`.

```php
$client->loginUser($reader);
$client->request('POST', '/admin/_preview/render/article/page/1', server: ['HTTP_X_PHIL_LIVE_PREVIEW' => '1'], content: '{"fields":[["article[title]","Typed"]]}');

self::assertResponseStatusCodeSame(404);
```

# Installation

```sh
composer require phil/live-preview-bundle
```

The Flex recipe registers the bundle, writes `config/packages/phil_live_preview.yaml` and
`config/routes/phil_live_preview.yaml`, and says what is left to do. Without Flex, register the bundle in
`config/bundles.php`, after that of the kit it draws with:

```php
Phil\UxKitBundle\PhilUxKitBundle::class => ['all' => true],
Phil\LivePreviewBundle\PhilLivePreviewBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later and Symfony 8.2 or later, with the translator of FrameworkBundle turned on. It has
no table.

## The routes

Import them behind the firewall of the people who edit:

```yaml
# config/routes/phil_live_preview.yaml
phil_live_preview:
    resource: '@PhilLivePreviewBundle/config/routes.php'
    prefix: /admin/_preview
```

| Route | Method and path | What it answers |
|---|---|---|
| `phil_live_preview_frame` | `GET /frame` | The empty document previews are written in |
| `phil_live_preview_render` | `POST /render/{target}/{mode}/{id}` | The page rendered with the input of the form, and what the checks found |

## The recipes of the kit

The panel draws its buttons and its list with two recipes of `phil/ux-kit-bundle`, `button` and `select`: install them
as the [guide of the kit](https://github.com/parler-haut-interagir-librement/ux-kit-bundle/blob/main/doc/installation.md)
says. `symfony/ux-twig-component`, which renders them, comes with this bundle.

## The controller and the stylesheet

With `symfony/stimulus-bundle` and AssetMapper, turn the controller on in `assets/controllers.json`:

```json
{
    "controllers": {
        "@phil/live-preview-bundle": {
            "live-preview": { "enabled": true, "fetch": "eager" }
        }
    }
}
```

The import map needs `@hotwired/turbo` 8.0.13 or later: `php bin/console importmap:require @hotwired/turbo`. Turbo is
loaded with the first preview. When the page has not loaded Turbo by then, the controller turns its navigation (Turbo
Drive) off, so that the rest of your administration does not change.

Add the stylesheet to the page of the form:

```twig
<link rel="stylesheet" href="{{ asset('phil-live-preview/live-preview.css') }}">
```

## Headers

The frame sends its own `Content-Security-Policy` and `X-Frame-Options: SAMEORIGIN`. A web server or a proxy that adds
`X-Frame-Options: DENY` or `frame-ancestors 'none'` to every response leaves the frame empty: exclude the path of the
frame. The page of the form needs `frame-src 'self'` when its own policy limits frames.

When that page sends `Cross-Origin-Opener-Policy: same-origin`, send the same header with the frame: without it, the
browser cuts the window of the preview from the panel, and it stays empty.

## When the preview stays empty

The panel says why, in words for the person who edits. It names no header, address or error of your site:

| What the panel says | What to look at |
|---|---|
| A security setting blocks the preview | The server gives the page of the frame, and the browser refuses it: `X-Frame-Options` or `frame-ancestors` on the frame, `frame-src` on the page of the form. The console of the browser names the header. |
| The session seems to have ended | The firewall answered with a redirect or `401`. Any other redirect of these routes, to another language for example, is read the same way. |
| The browser holds back the cookies | Cookies are turned off, or your administration is framed by another site, which `SameSite` or the browser keeps them from. |
| The preview is on another address | The routes of the bundle have a `host` or a scheme other than that of the page of the form: import them for the same one. |
| The preview cannot be shown in this page | Another page answers in place of the frame: an error, or a route that comes before it. |

Protect the path of the routes with `access_control`, so that a session that ended is told from a refusal: without it,
the voters refuse the anonymous visitor and the answer is the `404` of a content that does not exist.

When a session ended, the panel asks for the page of the form once more, so that the next login comes back to it rather
than to the empty frame. Once the person has signed in again in another tab, the next change of the form loads the frame
again and shows the preview.

# Pages

With `pages`, the bundle serves five routes, imported under the prefix the application chooses:

```yaml
# config/routes/phil_digital_downloads.yaml
phil_digital_downloads:
    resource: '@PhilDigitalDownloadsBundle/config/routes.php'
    prefix: /downloads
```

| Route | Path | What it does |
|---|---|---|
| `phil_digital_downloads_page` | `GET /page/{secret}` | The download page of an address: each file, each format, each with a link signed now. 404 for a secret no page has. |
| `phil_digital_downloads_page_resend` | `GET, POST /page` | The form that emails a new page to an address that holds purchases. |
| `phil_digital_downloads_file` | `GET /file` | The download behind a signed link; 403 and a page that sends back to the email for a link expired, altered or revoked. |
| `phil_digital_downloads_giveaway` | `GET, POST /free/{product}` | The form of a free product, which emails a confirmation link. 404 for a product that is not free. |
| `phil_digital_downloads_giveaway_confirm` | `GET, POST /confirm/{secret}` | The page of the confirmation link: its button grants the files and opens the download page. |

Every page names an address, a purchase or a secret: it is sent `Cache-Control: private, no-store`, `X-Robots-Tag:
noindex` and `Referrer-Policy: no-referrer`, so that no cache keeps it and no link out of it carries the secret to
another site. A GET changes nothing; every form is a POST checked by the stateless CSRF token `phil_digital_downloads`,
which the bundle adds to FrameworkBundle's stateless tokens.

## Free products, by double opt-in

A product the catalogue returns with `free: true` has a form at `/free/{product}`. The visitor gives an address; the
bundle emails it a link to `/confirm/{secret}`, valid for `confirmation_lifetime`. The page of the link shows the files
and a button, with an optional name to stamp on the PDF in place of the address: the files are granted only by the
button, since mail scanners open links before people do. The button grants the files, gives the address a new download
page, redirects there, and emails it. The name holds 160 characters at most, so that it fits the mark beside the order.

- **The form says the same thing whatever happens**: "check your email", whether a link was sent, the same address
  asked less than a minute ago, or the address already holds the files. Nothing tells a visitor which addresses asked.
- **A link works once.** Asking again sends a new link and ends the previous one; confirming again grants nothing more.
- **A free PDF is stamped by default** with the holder's name or address, so that a copy shared further still names who
  asked for it; set `watermark: false` on the product to give it clean.
- **The address is not subscribed to anything.** A newsletter is a separate consent, which the application asks on its
  own form, unchecked by default.
- **Requests never confirmed are purged** by `phil:digital-downloads:purge`, to run once a day.

## The download page and its email

After a purchase, with `commerce`, and after a confirmed giveaway, the bundle issues a new page for the address and
emails it: `@PhilDigitalDownloads/email/page.txt.twig`, in the locale of the `Recipient`, or of the request. A new page
ends the previous one, once the mail server has accepted its email: a refusal leaves the link the buyer already has
working. After a confirmed giveaway alone, the new page opens at once, since the visitor is redirected to it. Whoever
lost the email asks again at `/page`: the bundle sends a new page only to an address that holds a purchase not revoked,
and answers the same either way.

The links on the page are signed when it is shown, for `link_lifetime`: a page left open longer is reloaded.

## The files

With `directory`, a file without a mark is served by `BinaryFileResponse` from `{directory}/{key}`; trust `X-Sendfile`
in the application (`BinaryFileResponse::trustXSendfileTypeHeader()`) to hand it to FrankenPHP or the web server. A key
that would leave the directory names no file. With `reader`, the bytes are read by the application's service. A stamped
PDF is always stamped in memory, and kept in `stamp_cache` under `Delivery::cacheKey()` when one is given.

Each download is sent as an attachment, with its file name in UTF-8 and in ASCII for older browsers, its media type,
and `X-Content-Type-Options: nosniff`.

## Limiting the forms

The two forms send an email. The form of a free product keeps a minute between two requests of the same address and
product; the form that sends the page again has no delay of its own. Limit both with `phil/rate-limit-bundle`, by the
route default `_rate_limit` on the import, or by the application's own limiter.

## Templates and emails

Every template lives under `@PhilDigitalDownloads/` and can be overridden in
`templates/bundles/PhilDigitalDownloadsBundle/`: `layout.html.twig`, `page/show.html.twig`, `page/resend.html.twig`,
`giveaway/request.html.twig`, `giveaway/confirm.html.twig`, `sent.html.twig`, `refused.html.twig`,
`email/confirm.txt.twig` and `email/page.txt.twig`. Their words are in the domain `phil_digital_downloads`, in English
and in French.

The emails go out in plain text through Mailer's transports, from `pages.from`, never through `MailerInterface`: with
`SendEmailMessage` routed to a Messenger transport, a secret link would wait in a queue. An address
no email can be written to is refused with the form.

The emails of the forms leave after the response, at `kernel.terminate`, so that the time of the answer tells nobody
whether one was sent. A refusal is logged by the class and the code of its exception, never its message, which often
repeats the address; the form has already answered "check your email", and invites to ask again. A confirmation link
refused is forgotten, so that the address asks again without waiting a minute. After a purchase, the refusal is logged
the same way and the payment goes on.

Under PHP-FPM, FrankenPHP and LiteSpeed, the response is closed before `kernel.terminate`. Another server, such as
`mod_php`, keeps the connection open until the work ends: its answer takes longer when an email is sent.

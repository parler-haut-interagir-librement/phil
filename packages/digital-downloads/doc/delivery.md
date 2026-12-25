# Delivery

## The catalogue

A `Product` sells one or more `File`, each in one or more `Format`: a book in PDF and EPUB, an album in a ZIP. A format
names the storage key of its bytes, its media type, the file name the buyer receives and its size. A file has a
version, which the application raises when it replaces the bytes: `File::revised()` gives the new version with its new
formats, `File::withdraw()` stops selling a file.

```php
use Phil\DigitalDownloads\File;
use Phil\DigitalDownloads\Format;
use Phil\DigitalDownloads\Product;

new Product('field-guide', [
    new File('book', 'The field guide', '1.0', [
        new Format('pdf', 'books/field-guide-1.0.pdf', Format::PDF, 'field-guide.pdf', 4_200_000),
        new Format('epub', 'books/field-guide-1.0.epub', 'application/epub+zip', 'field-guide.epub', 2_900_000),
    ]),
    new File('maps', 'The maps', '1', [new Format('zip', 'books/maps.zip', 'application/zip', 'maps.zip', 9_000_000)]),
]);
```

A product handed out for free says so with `free: true`: `Giveaways` gives only those (see below).

## Granting and refunding

Call `grant()` once the order is paid, for each digital product it holds, and `revokeOrder()` once it is refunded or
cancelled after payment. Both are safe to call again: the same order and product grant once, and a right is revoked
once. The package does not listen to an order system: the application calls them from its own events.

```php
$downloads->grant($order->number, $order->email, 'field-guide', $order->buyerName);
$downloads->revokeOrder($order->number);
```

`grant()` refuses a name that cannot be stamped beside the order: empty, longer than the 200 characters of the line once
the order is on it, or holding a control or invisible character. `Downloads::stampedName()` checks one before: grant
without a name when it throws, so that a payment never stops on a name.

`revokeOrder()` works at once. An application that calls it when the refund is asked, before the processor confirms it,
takes the files back before the money has left; if the refund then fails, `restoreOrder()` gives the rights back. It
also serves an order refunded, then paid again: `grant()` of the same order and product returns the right already kept,
revoked or not.

The right keeps the files the product sells at that moment. Later:

| The catalogue | The buyers who already hold the product |
|---|---|
| Revises a file | Download the new version |
| Withdraws a file | Keep it |
| Adds a file | Get it too |
| Adds a file with `forEarlierBuyers: false` | Do not get it: it is for later buyers |

`owners()` gives the addresses that hold a product, to tell them of a new version.

## Free files against an address

`Giveaways` gives a product marked `free` to an address by double opt-in: the address asks, receives a link, and only
opening the link grants the product. Nobody receives files, or the emails that follow, for an address they do not
read.

```php
use Phil\DigitalDownloads\Doctrine\DbalClaimStore;
use Phil\DigitalDownloads\Giveaways;

$giveaways = new Giveaways($downloads, $catalog, new DbalClaimStore($connection), $clock);

// The form: send the link only when there is a secret, and say the same thing either way.
$secret = $giveaways->request($email, 'sample-chapter');

// The page of the link shows what it gives, and a button: a GET changes nothing, since mail scanners open links.
$claim = $giveaways->claim($secret);

// The button.
$right = $giveaways->confirm($secret, $name);
```

- `request()` keeps the SHA-256 of a secret of 256 bits, and returns the secret for the link; it returns `null` when
  the same address asked for the same product less than a minute ago (`RESEND_AFTER`), so that a form sent again does
  not flood a mailbox. A new request ends the link of the previous one.
- `withdraw()` forgets a request whose link could not be sent, so that the address asks again without waiting a minute.
- `confirm()` works once, while the link works: a day by default, from 10 minutes to 7 days. It grants the product
  under the order `orderOf($email)` — `free:` and 32 hexadecimal characters of the SHA-256 of the address —, so that
  asking again grants once, and `revokeOrder(Giveaways::orderOf($email))` takes back every free product of the address.
- `purge()` removes the requests never confirmed whose link has expired: run it every day.

The right is an `Entitlement` like a sale's: it shows on the address's download page, and its links work the same.
Subscribing the address to a newsletter is a separate consent, which the application asks in the form, unchecked.

## The download page

`issuePage()` gives the address a new page and returns its secret, 256 bits in base64url. The application puts it in
the address of the page it sends by email — `/downloads/{secret}` — and never stores it: the package keeps only its
SHA-256. A new page ends the previous one, so a buyer who lost the email asks for a new one by their address, and the
application sends it to that address only.

An application that sends the address by email draws the secret with `Downloads::drawSecret()`, sends it, and only then
opens the page with `openPage()`: if the mail server refuses the message, the address the buyer already has still works.

An address is the same whatever the case of its domain, but its local part is kept as the shop received it:
`Zoe@example.org` and `zoe@example.org` may be two mailboxes, and each has its own page.

`shelf()` gives what the page shows: every purchase of the address that is not revoked and whose product is still in
the catalogue, newest first, each with the files the buyer may download. It gives `null` for a secret no page has: the
application answers 404, and offers to send a new page.

## The links

On the page, each format of each file is a link to the application's download route. `link()` checks that the
purchase is on the page and that it covers the file in that format, then signs the route's address with the purchase,
the file and the format added to its query, valid for the lifetime given to `Downloads`. Sign the links when the page
is shown, or when the buyer clicks, through a small route that redirects.

`deliver()` checks the request: its signature, its expiry, and the purchase again, so a refund since the link was
signed stops it. It gives a `Delivery`, or throws `DownloadRefused`, whose message is for the logs: tell the buyer only
that the link no longer works, and send them back to their page.

## Serving the files

A `Delivery` names the format to serve, and the mark to stamp when the product is stamped and the format is a PDF.

Whether a product is stamped depends on how it is handed out: a free product is stamped by default, so that a copy
shared further still names who asked for it; a product for sale is not, so that a buyer gets the clean file they paid
for. `watermark: true` or `false` on the product overrides the default. The mark is the holder's name, or address, and
the order: `Zoé Côté · A-1042` for a sale, `zoe@example.org · free:…` for a giveaway. When that line
does not hold them, as with a very long address, the order is stamped alone and the file is delivered.

Without a mark, serve the stored file without reading it in PHP. With FrankenPHP, or any server that honours
`X-Sendfile`, a `BinaryFileResponse` hands the file to the server once the application trusts the header:

```php
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

BinaryFileResponse::trustXSendfileTypeHeader();

$response = new BinaryFileResponse($storageRoot.'/'.$delivery->format->key);
$response->headers->set('Content-Type', $delivery->format->mediaType);
$response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $delivery->format->filename);
```

With a mark, `FileContents::of()` reads the bytes and stamps them. The stamp reads the whole PDF in memory, and gives
the same bytes for the same file and the same buyer: cache them under `Delivery::cacheKey()`, which changes with the
file's version and the mark, and serve the cached file as above.

An unreadable or encrypted PDF throws `UnreadablePdf` rather than being delivered unmarked: check each PDF of a stamped
product with `Watermarker::check()` when it is uploaded, and refuse the upload when it throws. A format is a PDF by its
media type, `application/pdf` or `application/x-pdf`, or by the `.pdf` extension of its file name, so that a PDF
served under another type is stamped all the same.

```php
use Phil\PdfWatermark\Exception\UnreadablePdf;
use Phil\PdfWatermark\Watermarker;

try {
    new Watermarker()->check($uploadedBytes);
} catch (UnreadablePdf $unreadable) {
    // Refuse the upload, with $unreadable->getMessage().
}
```

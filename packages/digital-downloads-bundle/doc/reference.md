# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Phil\DigitalDownloadsBundle\PhilDigitalDownloadsBundle` | The bundle: its configuration `phil_digital_downloads` and its services. |
| `Infrastructure\Commerce\CommercePurchases` | The bridge with `phil/commerce-bundle`: grants the downloads of a paid order, revokes them on a full refund or a cancellation. |
| `Application\Recipient` | Who receives the files of an order: the address of the download page and the name stamped on the PDF. |
| `Application\Port\Recipients` | The address of the buyer of an order, which the application gives. |
| `Infrastructure\Doctrine\DownloadsSchemaListener` | Adds the three tables of `phil/digital-downloads` to the schema the ORM generates for their connection. |
| `Infrastructure\Http\PageController` | The download page at its secret address, and the form that sends the page again. |
| `Infrastructure\Http\FileController` | The download behind a signed link: the file from the directory, read, or stamped. |
| `Infrastructure\Http\GiveawayController` | The form of a free product and the page of its confirmation link. |
| `Infrastructure\Http\Pages` | Renders the templates, private and never cached, with the CSRF token and the layout. |
| `Infrastructure\Http\DownloadsGuard` | The stateless CSRF check of the forms, token `phil_digital_downloads`. |
| `Infrastructure\Http\AfterResponse` | The work of the forms kept until the response is sent: `defer()`, run at `kernel.terminate`. |
| `Infrastructure\Mailer\DownloadMail` | The confirmation and page emails, in plain text, through Mailer's transports. |
| `Infrastructure\Mailer\DownloadPages` | Emails an address its new download page, then opens it. |
| `Infrastructure\Mailer\MailAttempt` | Sends an email whose refusal is logged, without any address, rather than thrown. |
| `Infrastructure\Routing\PublicOrigin` | The links of the emails on `pages.public_origin`, and the refusal to boot in `prod` when nothing bounds their host. |
| `Infrastructure\Storage\DirectoryFiles` | The files under one directory, by storage key; a key that leaves the directory names nothing. |
| `Infrastructure\Console\PurgeCommand` | `phil:digital-downloads:purge`: removes the requests for free products never confirmed. |
| `Infrastructure\Console\MigrateKeysCommand` | `phil:digital-downloads:migrate-keys`: moves the rights of `phil/digital-downloads` 0.1 to the address of their order, with `commerce` and the `doctrine` store. |

## Services

| Service | What it is |
|---|---|
| `Phil\DigitalDownloads\Downloads` | Public: grants, revokes, issues the pages, signs the links and delivers. |
| `Phil\DigitalDownloads\Contract\EntitlementStore` | Public alias of the store: `DbalEntitlementStore`, or `InMemoryEntitlementStore`, reset between requests. |
| `Phil\DigitalDownloads\Giveaways` | Public: gives the free products against a confirmed address. |
| `Phil\DigitalDownloads\Contract\ClaimStore` | Public alias of the store of the requests: `DbalClaimStore`, or `InMemoryClaimStore`, reset between requests. |
| `Phil\DigitalDownloads\Contract\FileReader` | With `pages`: alias of `DirectoryFiles`, or of the service named in `pages.reader`. |
| The three controllers | Public, with `pages` only, tagged `controller.service_arguments`. |
| `Phil\DigitalDownloads\Contract\Catalog` | Alias of the service named in `catalog`. |
| `Phil\DigitalDownloadsBundle\Infrastructure\Commerce\CommercePurchases` | Public, with `commerce` only: the listener of `OrderPurchased`, `OrderRefunded` and `OrderCancelled`. |

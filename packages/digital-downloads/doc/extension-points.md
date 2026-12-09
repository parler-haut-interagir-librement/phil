# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Describe the products from the application's database | Implement `Contract\Catalog` |
| Keep the rights and the pages elsewhere | Implement `Contract\EntitlementStore`; the abstract test `EntitlementStoreContract` checks it |
| Read the stored bytes, from a disk, a filesystem library or an object store | Implement `Contract\FileReader` |
| Change the line stamped on the PDF | Give `FileContents` a `Watermarker` of another size, margin or grey |
| Change how long a link works | Pass `lifetime` to `Downloads`, from 60 to 86 400 seconds |

The values and services are final. Every exception implements `Exception\DownloadsException`: `InvalidDownload` for a
value that breaks the package's rules, `DownloadRefused` for a link or a download refused.

## What it does not do

- It does not send the emails, nor choose their words: the application sends the address of the page.
- It does not listen to an order system: the application calls `grant()` and `revokeOrder()`.
- It does not count downloads, limit them or tie them to a device.
- It does not stamp a format other than PDF.

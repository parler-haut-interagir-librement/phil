# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Store the contracts elsewhere than with Doctrine | Implement `Phil\ContractsBundle\Domain\Contract\ContractRepository`, and declare the services of the bundle with it |
| Mail each signer their link | Listen to `SignatureRequested`, whose `token` is the only readable copy of the link's secret: send it, never log nor store it |
| Act on a contract's life — an invoice, an access, a reminder to renew | Listen to `ContractSent`, `SignatureRecorded`, `ContractCompleted`, `ContractDeclined`, `ContractExpired`, `ContractTerminated`, `ContractRenewed` and `ContractEnding` |
| Print the contract | Render `Contract::$document` with the certificate's `toText()` after it, with phil/paged-media for a PDF for instance |
| Answer access requests | Install phil/privacy-bundle; the bundle tags its exporter `phil_privacy.exporter` |

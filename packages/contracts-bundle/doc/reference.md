# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Phil\ContractsBundle\PhilContractsBundle` | The bundle: its configuration `phil_contracts`, the Doctrine mapping and its services. |
| `Phil\ContractsBundle\Application\Contracts` | What happens to a contract: draft, send, open, sign, decline, remind, expire, terminate, renew, certificate. |
| `Phil\ContractsBundle\Application\FollowUp` | The daily round: reminders, expiries, endings. |
| `Phil\ContractsBundle\Application\Signing` | What a signing link opens: the contract and its signer. |
| `Phil\ContractsBundle\Application\ConfiguredTemplates` | Reads the configured templates into a catalogue. |
| `Phil\ContractsBundle\Domain\Template\ContractTemplate` | A version of a contract's text, its fields, roles, order, deadline and term. |
| `Phil\ContractsBundle\Domain\Template\TemplateCatalog` | The templates, by code. |
| `Phil\ContractsBundle\Domain\Template\DocumentFormat` | Text, Markdown or HTML, and how a value is escaped into each. |
| `Phil\ContractsBundle\Domain\Template\SigningOrder` | Sequential or parallel. |
| `Phil\ContractsBundle\Domain\Model\Contract` | A contract, mapped on `phil_contract`. |
| `Phil\ContractsBundle\Domain\Model\Signer` | A signer of a contract, mapped on `phil_contract_signer`. |
| `Phil\ContractsBundle\Domain\Model\JournalEntry` | A line of a contract's journal, mapped on `phil_contract_journal`. |
| `Phil\ContractsBundle\Domain\Signing\ContractStatus` | The computed statuses. |
| `Phil\ContractsBundle\Domain\Signing\JournalKind` | What a journal line records. |
| `Phil\ContractsBundle\Domain\Signing\SigningToken` | The secret of a signing link. |
| `Phil\ContractsBundle\Domain\Signing\SignerDetails` | Who signs for a role. |
| `Phil\ContractsBundle\Domain\Signing\Evidence` | Where a signature or a refusal came from. |
| `Phil\ContractsBundle\Domain\Signing\CompletionCertificate` | The record of a signed contract, as data or text. |
| `Phil\ContractsBundle\Domain\Contract\ContractRepository` | The port of the storage. |
| `Phil\ContractsBundle\Domain\Event\ContractSent`, `SignatureRequested`, `SignatureRecorded`, `ContractCompleted`, `ContractDeclined`, `ContractExpired`, `ContractTerminated`, `ContractRenewed`, `ContractEnding` | The events of a contract's life, on `ContractEvent`. |
| `Phil\ContractsBundle\Domain\Exception\ContractRefused` | What the domain throws. |
| `Phil\ContractsBundle\Infrastructure\Doctrine\DoctrineContractRepository` | The storage on the Doctrine ORM. |
| `Phil\ContractsBundle\Infrastructure\Doctrine\BinaryKeysListener` | The identifiers in `utf8mb4_bin` on MySQL and MariaDB, at the ORM's `loadClassMetadata`. |
| `Phil\ContractsBundle\Infrastructure\Console\FollowUpCommand` | `phil:contracts:follow-up`. |
| `Phil\ContractsBundle\Infrastructure\Privacy\ContractPrivacy` | The contracts and signatures in an access request. |

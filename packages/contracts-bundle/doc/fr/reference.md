<!-- phil-dev source-sha256=206e590d0eea534ab155ca2970d979f66104587e1dca2aa4a2384e5742db6c13 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Phil\ContractsBundle\PhilContractsBundle` | Le bundle : sa configuration `phil_contracts`, le mappage Doctrine et ses services. |
| `Phil\ContractsBundle\Application\Contracts` | Ce qui arrive à un contrat : rédiger, envoyer, ouvrir, signer, refuser, rappeler, expirer, résilier, renouveler, certificat. |
| `Phil\ContractsBundle\Application\FollowUp` | Le passage quotidien : rappels, expirations, échéances. |
| `Phil\ContractsBundle\Application\Signing` | Ce qu'ouvre un lien de signature : le contrat et son signataire. |
| `Phil\ContractsBundle\Application\ConfiguredTemplates` | Lit les gabarits configurés en un catalogue. |
| `Phil\ContractsBundle\Domain\Template\ContractTemplate` | Une version du texte d'un contrat, ses champs, rôles, ordre, délai et durée. |
| `Phil\ContractsBundle\Domain\Template\TemplateCatalog` | Les gabarits, par code. |
| `Phil\ContractsBundle\Domain\Template\DocumentFormat` | Texte, Markdown ou HTML, et comment une valeur y est échappée. |
| `Phil\ContractsBundle\Domain\Template\SigningOrder` | Séquentiel ou parallèle. |
| `Phil\ContractsBundle\Domain\Model\Contract` | Un contrat, mappé sur `phil_contract`. |
| `Phil\ContractsBundle\Domain\Model\Signer` | Un signataire d'un contrat, mappé sur `phil_contract_signer`. |
| `Phil\ContractsBundle\Domain\Model\JournalEntry` | Une ligne du journal d'un contrat, mappée sur `phil_contract_journal`. |
| `Phil\ContractsBundle\Domain\Signing\ContractStatus` | Les statuts calculés. |
| `Phil\ContractsBundle\Domain\Signing\JournalKind` | Ce que consigne une ligne du journal. |
| `Phil\ContractsBundle\Domain\Signing\SigningToken` | Le secret d'un lien de signature. |
| `Phil\ContractsBundle\Domain\Signing\SignerDetails` | Qui signe pour un rôle. |
| `Phil\ContractsBundle\Domain\Signing\Evidence` | D'où viennent une signature ou un refus. |
| `Phil\ContractsBundle\Domain\Signing\CompletionCertificate` | La trace d'un contrat signé, en données ou en texte. |
| `Phil\ContractsBundle\Domain\Contract\ContractRepository` | Le port du stockage. |
| `Phil\ContractsBundle\Domain\Event\ContractSent`, `SignatureRequested`, `SignatureRecorded`, `ContractCompleted`, `ContractDeclined`, `ContractExpired`, `ContractTerminated`, `ContractRenewed`, `ContractEnding` | Les événements de la vie d'un contrat, sur `ContractEvent`. |
| `Phil\ContractsBundle\Domain\Exception\ContractRefused` | Ce que lance le contexte. |
| `Phil\ContractsBundle\Infrastructure\Doctrine\DoctrineContractRepository` | Le stockage sur Doctrine ORM. |
| `Phil\ContractsBundle\Infrastructure\Doctrine\BinaryKeysListener` | Les identifiants en `utf8mb4_bin` sur MySQL et MariaDB, à l'événement `loadClassMetadata` de l'ORM. |
| `Phil\ContractsBundle\Infrastructure\Console\FollowUpCommand` | `phil:contracts:follow-up`. |
| `Phil\ContractsBundle\Infrastructure\Privacy\ContractPrivacy` | Les contrats et les signatures dans une demande d'accès. |

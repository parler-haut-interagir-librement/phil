# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `PhilSecretSantaBundle` | The bundle: its configuration `phil_secret_santa` and its services. |
| `Application\GiftExchanges` | Opens, draws and closes exchanges; gives each person their own part of them. |
| `Application\ExchangeOverview` | What the organizer reads of an exchange, without its pairs. |
| `Application\PersonalPart` | What an exchange keeps on one person, opened for their access request. |
| `Application\QuestionView` | A question and its answer, without the giver. |
| `Application\Sealer` | Seals and opens the stored values, bound to their place. |
| `Domain\Exchange\Exchange` | An exchange: organizer, participants, delivery, when addresses are shown, sealed draw. |
| `Domain\Exchange\Question` | A sealed question, which names its giver alone. |
| `Domain\Exchange\Delivery` | In person or by post. |
| `Domain\Contract\ExchangeRepository` | Where exchanges, addresses and questions are kept. |
| `Domain\Exception\SecretSantaRefusal` | Every refusal of the bundle. |
| `Domain\Exception\AccessDenied` | Someone asked for what is not theirs. |
| `Domain\Exception\NotAvailable` | What is asked does not exist yet, or can no longer happen. |
| `Domain\Exception\InvalidRequest` | A value never accepted. |
| `Domain\Exception\ExchangeNotFound` | No exchange has this identifier. |
| `Domain\Exception\TamperedData` | A sealed value that does not open. |
| `Infrastructure\Doctrine\DbalExchanges` | The store on Doctrine DBAL. |
| `Infrastructure\Doctrine\SecretSantaTables` | The three tables, added to a DBAL schema. |
| `Infrastructure\Doctrine\SchemaListener` | Adds the tables to the schema the ORM generates. |
| `Infrastructure\Privacy\SecretSantaPrivacy` | The export and the erasure of phil/privacy-bundle. |
| `Infrastructure\InMemory\InMemoryExchanges` | The store in memory, for tests. |

## Services

| Service | Class |
|---|---|
| `Phil\SecretSantaBundle\Application\GiftExchanges` (public) | `GiftExchanges` |
| `Phil\SecretSantaBundle\Domain\Contract\ExchangeRepository` | `DbalExchanges`, or `InMemoryExchanges` with `store: memory` |
| `Phil\SecretSantaBundle\Infrastructure\Privacy\SecretSantaPrivacy`, with phil/privacy-bundle | `SecretSantaPrivacy` |
| `phil_secret_santa.sealer` | `Sealer` |
| `phil_secret_santa.drawer` | `Phil\SecretSanta\Drawer` |
| `phil_secret_santa.clock` | `Symfony\Component\Clock\Clock` |

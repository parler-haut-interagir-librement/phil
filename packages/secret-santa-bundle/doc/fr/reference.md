<!-- phil-dev source-sha256=14ec4c86a18bca173f04234e129394da499da0d0a7fe2d3d327b34a19d6260e1 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `PhilSecretSantaBundle` | Le bundle : sa configuration `phil_secret_santa` et ses services. |
| `Application\GiftExchanges` | Ouvre, tire et ferme les échanges ; donne à chacun sa propre part. |
| `Application\ExchangeOverview` | Ce que l'organisateur lit d'un échange, sans ses paires. |
| `Application\PersonalPart` | Ce qu'un échange garde sur une personne, ouvert pour sa demande d'accès. |
| `Application\QuestionView` | Une question et sa réponse, sans le donneur. |
| `Application\Sealer` | Scelle et ouvre les valeurs gardées, liées à leur place. |
| `Domain\Exchange\Exchange` | Un échange : organisateur, participants, trajet, moment des adresses, tirage scellé. |
| `Domain\Exchange\Question` | Une question scellée, qui nomme son seul donneur. |
| `Domain\Exchange\Delivery` | En personne ou par la poste. |
| `Domain\Contract\ExchangeRepository` | Où sont gardés les échanges, les adresses et les questions. |
| `Domain\Exception\SecretSantaRefusal` | Chaque refus du bundle. |
| `Domain\Exception\AccessDenied` | Quelqu'un a demandé ce qui n'est pas à lui. |
| `Domain\Exception\NotAvailable` | Ce qui est demandé n'existe pas encore, ou ne peut plus arriver. |
| `Domain\Exception\InvalidRequest` | Une valeur jamais acceptée. |
| `Domain\Exception\ExchangeNotFound` | Aucun échange n'a cet identifiant. |
| `Domain\Exception\TamperedData` | Une valeur scellée qui ne s'ouvre pas. |
| `Infrastructure\Doctrine\DbalExchanges` | Le magasin sur Doctrine DBAL. |
| `Infrastructure\Doctrine\SecretSantaTables` | Les trois tables, ajoutées à un schéma DBAL. |
| `Infrastructure\Doctrine\SchemaListener` | Ajoute les tables au schéma que génère l'ORM. |
| `Infrastructure\Privacy\SecretSantaPrivacy` | L'export et l'effacement de phil/privacy-bundle. |
| `Infrastructure\InMemory\InMemoryExchanges` | Le magasin en mémoire, pour les tests. |

## Services

| Service | Classe |
|---|---|
| `Phil\SecretSantaBundle\Application\GiftExchanges` (public) | `GiftExchanges` |
| `Phil\SecretSantaBundle\Domain\Contract\ExchangeRepository` | `DbalExchanges`, ou `InMemoryExchanges` avec `store: memory` |
| `Phil\SecretSantaBundle\Infrastructure\Privacy\SecretSantaPrivacy`, avec phil/privacy-bundle | `SecretSantaPrivacy` |
| `phil_secret_santa.sealer` | `Sealer` |
| `phil_secret_santa.drawer` | `Phil\SecretSanta\Drawer` |
| `phil_secret_santa.clock` | `Symfony\Component\Clock\Clock` |

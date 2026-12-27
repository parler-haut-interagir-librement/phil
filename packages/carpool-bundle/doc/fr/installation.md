<!-- phil-dev source-sha256=7be9083dfcfaafe604f14855f84ac391a1db1232d1e2153d96a43e0649f13755 -->
# Installation

```sh
composer require phil/carpool-bundle
```

La recette Flex inscrit le bundle, écrit `config/packages/phil_carpool.yaml`, qui active la purge, et
`config/routes/phil_carpool.yaml`. Sans Flex, inscrivez le bundle dans `config/bundles.php` :

```php
Phil\CarpoolBundle\PhilCarpoolBundle::class => ['all' => true],
```

Le paquet exige PHP 8.5 ou une version plus récente avec `ext-mbstring`, Symfony 8.2 ou une version plus récente et
Doctrine ORM 3.8 ou une version plus récente.

## Les tables

Les entités sont mappées quand DoctrineBundle est enregistré. Écrivez la migration, lisez-la, puis exécutez-la :

```sh
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

Elle crée quatre tables : `phil_carpool_event`, `phil_carpool_ride`, `phil_carpool_request` et `phil_carpool_waiting`.

### Collation des clés

**Les clés se comparent octet par octet**, comme PHP les compare : l'évènement `Fall` n'est jamais l'évènement `fall`.
Un membre se cherche par le SHA-256 de son identifiant, qu'aucune collation ne confond : ces colonnes restent telles
quelles. `BinaryKeysListener` donne à ces champs la collation binaire quand l'ORM charge leurs métadonnées sur MySQL ou
MariaDB ; le mappage lui-même reste le même sur toutes les plateformes.

| Table | Colonnes en `utf8mb4_bin` sur MySQL et MariaDB |
|---|---|
| `phil_carpool_event` | `id` |
| `phil_carpool_request` | `event_id` |
| `phil_carpool_ride` | `event_id` |
| `phil_carpool_waiting` | `event_id` |

Sur MySQL et MariaDB, ces colonnes prennent le jeu de caractères `utf8mb4` et la collation `utf8mb4_bin` : la collation
par défaut de MySQL 8, `utf8mb4_0900_ai_ci`, ignore la casse et les accents. PostgreSQL et SQLite comparent déjà les
octets : leurs colonnes gardent la valeur par défaut.

### Mise à niveau depuis 0.1

Avant la 0.2, ces colonnes gardaient la collation par défaut de la connexion sur MySQL et MariaDB.
`doctrine:migrations:diff` écrit la migration qui les amène à `utf8mb4_bin` ; exécutez-la avec
`doctrine:migrations:migrate`. Elle a été essayée sur MySQL 8.4 et MariaDB 11.8. Le serveur réécrit les tables et
retient les écritures pendant ce temps : choisissez un moment calme pour les grandes. Chaque ligne est gardée. Sur
PostgreSQL et SQLite, le diff n'a rien à écrire.

**Ce que la collation avait déjà confondu reste à réparer.** Quand l'évènement `Fall` existait, enregistrer `fall`
échouait : enregistrez-le de nouveau après la migration. Rien n'a été écrit sous le mauvais évènement.

## Les pages

```yaml
# config/routes/phil_carpool.yaml
phil_carpool:
    resource: '@PhilCarpoolBundle/config/routes.php'
    prefix: /carpool
```

| Route | Page |
|---|---|
| `phil_carpool_board` | Les trajets d'un événement, `/carpool/{event}`. |
| `phil_carpool_offer` | Le formulaire qui offre un trajet. |
| `phil_carpool_ride` | Un trajet : demander des places, répondre. |
| `phil_carpool_edit` | Le formulaire qui modifie un trajet, pour la personne au volant. |
| `phil_carpool_mine` | Ce qu'un membre conduit, a demandé et attend. |
| `phil_carpool_waiting` | Le formulaire d'inscription à la liste d'attente. |
| `phil_carpool_team` | La liste d'attente et les trajets, pour l'équipe de l'événement. |

Elles demandent `symfony/security-bundle`, `symfony/security-csrf`, `symfony/twig-bundle`, `symfony/translation`,
`twig/extra-bundle` et `twig/intl-extra`, qui écrit les dates et les montants :

```sh
composer require symfony/security-bundle symfony/security-csrf symfony/twig-bundle symfony/translation twig/extra-bundle twig/intl-extra
```

Sans Twig, le routeur, le traducteur ou la protection CSRF de FrameworkBundle, les pages ne sont pas enregistrées.

## Qui entre

Les pages demandent deux attributs aux voteurs de l'application, avec le `CarpoolEvent` pour sujet :
`PHIL_CARPOOL_JOIN` pour un participant, `PHIL_CARPOOL_TEAM` pour l'équipe. **Sans voteur, personne n'entre.** Un
exemple, où `RegistrationRepository` est à vous :

```php
namespace App\Security;

use App\Repository\RegistrationRepository;
use Phil\CarpoolBundle\Domain\Model\CarpoolEvent;
use Phil\CarpoolBundle\Infrastructure\Security\VotedEventAccess;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * @extends Voter<string, CarpoolEvent>
 */
final class CarpoolVoter extends Voter
{
    public function __construct(private readonly RegistrationRepository $registrations)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $subject instanceof CarpoolEvent && \in_array($attribute, [VotedEventAccess::JOIN, VotedEventAccess::TEAM], true);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();

        if (null === $user) {
            return false;
        }

        return VotedEventAccess::TEAM === $attribute
            ? \in_array('ROLE_ORGANISER', $user->getRoles(), true)
            : $this->registrations->isRegistered($subject->id, $user->getUserIdentifier());
    }
}
```

Les services ne vérifient rien de cela : une personne au volant n'atteint que ses propres trajets, mais c'est à
l'appelant de vérifier qu'un membre participe à l'événement.

## La fin d'un événement

La recette met la purge à l'horaire, 14 jours après l'événement : gardez un worker sur `scheduler_phil_carpool`. Sans la
recette, activez la purge. Voyez [Vie privée](privacy.md#la-purge-après-lévénement).

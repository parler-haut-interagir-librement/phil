# Installation

```sh
composer require phil/carpool-bundle
```

The Flex recipe registers the bundle, writes `config/packages/phil_carpool.yaml`, which turns the purge on, and
`config/routes/phil_carpool.yaml`. Without Flex, register the bundle in `config/bundles.php`:

```php
Phil\CarpoolBundle\PhilCarpoolBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later with `ext-mbstring`, Symfony 8.2 or later and Doctrine ORM 3.8 or later.

## The tables

The entities are mapped when DoctrineBundle is registered. Write the migration, read it, then run it:

```sh
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

It creates four tables: `phil_carpool_event`, `phil_carpool_ride`, `phil_carpool_request` and `phil_carpool_waiting`.

### Collation of the keys

**Keys compare byte by byte**, as PHP compares them: the event `Fall` is never the event `fall`. A member is searched by
the SHA-256 of the identifier, which no collation confuses: these columns stay as they were. `BinaryKeysListener` gives
these fields the binary collation when the ORM loads their metadata on MySQL or MariaDB; the mapping itself stays the
same on every platform.

| Table | Columns in `utf8mb4_bin` on MySQL and MariaDB |
|---|---|
| `phil_carpool_event` | `id` |
| `phil_carpool_request` | `event_id` |
| `phil_carpool_ride` | `event_id` |
| `phil_carpool_waiting` | `event_id` |

On MySQL and MariaDB, these columns take the `utf8mb4` character set and the `utf8mb4_bin` collation: the default
collation of MySQL 8, `utf8mb4_0900_ai_ci`, folds case and accents. PostgreSQL and SQLite already compare bytes: their
columns keep the default.

### Upgrading from 0.1

Until 0.2, these columns kept the default collation of the connection on MySQL and MariaDB. `doctrine:migrations:diff`
writes the migration that brings them to `utf8mb4_bin`; run it with `doctrine:migrations:migrate`. It was tried on MySQL
8.4 and MariaDB 11.8. The server rewrites the tables and holds the writes meanwhile: choose a quiet moment for large
ones. Every row is kept. On PostgreSQL and SQLite the diff has nothing to write.

**What the collation had already confused stays to be repaired.** When the event `Fall` was there, saving `fall` failed:
save it again after the migration. Nothing was written under the wrong event.

## The pages

```yaml
# config/routes/phil_carpool.yaml
phil_carpool:
    resource: '@PhilCarpoolBundle/config/routes.php'
    prefix: /carpool
```

| Route | Page |
|---|---|
| `phil_carpool_board` | The rides of an event, `/carpool/{event}`. |
| `phil_carpool_offer` | The form that offers a ride. |
| `phil_carpool_ride` | A ride: asking for seats, answering. |
| `phil_carpool_edit` | The form that changes a ride, for its driver. |
| `phil_carpool_mine` | What a member drives, asked for and waits for. |
| `phil_carpool_waiting` | The form that joins the waiting list. |
| `phil_carpool_team` | The waiting list and the rides, for the team of the event. |

They need `symfony/security-bundle`, `symfony/security-csrf`, `symfony/twig-bundle`, `symfony/translation`,
`twig/extra-bundle` and `twig/intl-extra`, which writes the dates and the amounts:

```sh
composer require symfony/security-bundle symfony/security-csrf symfony/twig-bundle symfony/translation twig/extra-bundle twig/intl-extra
```

Without Twig, the router, the translator or the CSRF protection of FrameworkBundle, the pages are not registered.

## Who gets in

The pages ask the voters of the application two attributes, with the `CarpoolEvent` as their subject:
`PHIL_CARPOOL_JOIN` for a participant, `PHIL_CARPOOL_TEAM` for the team. **Without a voter, nobody gets in.** An
example, where `RegistrationRepository` is yours:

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

The services check none of this: a driver reaches their own rides only, but whether a member takes part in the event is
for the caller to check.

## The end of an event

The recipe schedules the purge, 14 days after the event: keep a worker on `scheduler_phil_carpool`. Without the recipe,
turn the purge on. See [Privacy](privacy.md#the-purge-after-the-event).

<!-- phil-dev source-sha256=559348a8d607b24b19d4e6a3d53989f78f5aa1f1508469fa76cd2a314b093993 -->
# Vérification

## Les droits

La bibliothèque ne décide d'aucun droit : l'application répond pour chaque contenu et chaque langue.

```php
namespace App\Content;

use Override;
use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentExpiry\Contract\ExpiryAccess;
use Symfony\Bundle\SecurityBundle\Security;

final readonly class SymfonyExpiryAccess implements ExpiryAccess
{
    public function __construct(private Security $security)
    {
    }

    #[Override]
    public function mayVerify(string $actor, Publication $publication, ?string $reviewer): bool
    {
        return $actor === $reviewer || $this->security->isGranted('ROLE_EDITOR');
    }

    #[Override]
    public function mayPlan(string $actor, Publication $publication): bool
    {
        return $this->security->isGranted('ROLE_EDITOR');
    }
}
```

Une personne est un identifiant stable — un UUID —, jamais une adresse courriel.

## Un responsable

```php
$reviews->assign($actor, $page, $reviewer);
$reviews->assign($actor, $page, $reviewer, everyDays: 90); // in place of the delay of the kind
$reviews->assign($actor, $page, null);                     // nobody any more
```

## Attester un contenu

```php
$reviews->verify($actor, $page, version: 7);
```

La version est celle qui était en ligne quand la personne a lu la page, `ExpiryState::$liveVersion`. Si une autre a été
publiée entre-temps, `ContentChanged` est lancée : personne n'atteste ce qu'il n'a pas lu.

## Attester plusieurs langues

```php
$report = $reviews->verifyLanguages($actor, $reference, ['fr' => 7, 'en' => 5]);

$report->verified; // the records, by language
$report->refused;  // the exceptions, by language
$report->pending;  // ['es']: not selected, it keeps its own date
```

Chaque langue est contrôlée selon son propre droit et sa propre version ; une langue refusée n'en arrête aucune autre.

## Les rappels

`Reminders::run()`, que la commande appelle, émet un `ReviewReminder` quand une vérification arrive bientôt à échéance,
puis un second, avec `isOverdue`, quand elle est échue. L'écouteur de l'application écrit au responsable ; `$reviewer`
vaut `null` quand personne ne répond du contenu.

Un contenu hors ligne n'est ni vérifié ni rappelé. Son délai est mis de côté, puis compté de nouveau à partir de sa
dernière vérification quand il est en ligne.

Chaque rappel est marqué envoyé avant de partir : deux passages simultanés l'envoient une fois. Quand un écouteur lance
une exception, elle est journalisée et le rappel est à refaire au passage suivant, avant les autres : celui qui échoue
toujours prend chaque jour une place de `--limit`.

## Données personnelles

Le stockage garde l'identifiant du responsable et celui de la dernière personne qui a vérifié chaque contenu.
`PersonalData::export()` donne ce qui concerne une personne, `PersonalData::forget()` retire son identifiant : les
contenus restent vérifiés, sans nom. Une piste d'audit suit ses propres règles.

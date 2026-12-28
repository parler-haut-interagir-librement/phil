<!-- phil-dev source-sha256=c3bf6d5ac933b16185492a6e7643d961531e52dd31b8042ea862e113f2939bcb -->
# phil/content-expiry

**Du contenu qui montre son âge, demande à être vérifié, reste sous embargo ou expire à une date, langue par langue,
dans Symfony.**

phil/content-expiry est une bibliothèque PHP pour un site sur `phil/content-bundle`. Une règle par genre de contenu dit
quand une vieille page en avertit ses lecteurs, à quel rythme quelqu'un doit la vérifier, et ce qu'elle devient à sa
date d'expiration.

- **Âge.** Passé un délai, les lecteurs apprennent qu'un contenu est ancien et peut être dépassé.
- **Vérification.** Une personne répond d'un contenu et atteste qu'il est toujours juste. Elle reçoit un rappel avant la
  fin de sa vérification, puis un autre quand elle est échue.
- **Expiration.** À sa date, un contenu est marqué, retiré du site, changé de rubrique, mis à la corbeille, ou passe par
  une transition de l'application. Une action refusée est réessayée chaque jour, et l'équipe est avertie.
- **Embargo.** Un contenu reste caché au public jusqu'à sa date, où il est publié. L'éditeur voit d'avance ce que voit
  le public juste avant chaque date et à cette date.

**Chaque langue est vérifiée séparément.** Vérifier le texte français ne dit rien de sa traduction, qui garde sa propre
date.

**Une publication planifiée dont la page a été supprimée est close, avec son motif**, pour que l'équipe sache pourquoi
elle n'est jamais venue.

## État

**Écrit et testé, pas encore publié.**

| Partie | État |
|---|---|
| Règles, âge et état d'un contenu | Écrit et testé |
| Vérification par langue, rappels | Écrit et testé |
| Embargo, expiration, aperçu daté | Écrit et testé |
| Horaire sur `phil/scheduled-transitions-bundle`, clôture des contenus supprimés | Écrit et testé |
| Stockage en mémoire et sur Doctrine DBAL | Écrit et testé |
| Piste d'audit, commande de console | Écrit et testé |
| Gabarits Twig, textes anglais et français | Écrit et testé |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, les services, les gabarits et les traductions. |
| [Règles et état](doc/fr/rules.md) | La règle d'un genre, l'âge, l'état d'un contenu. |
| [Vérification](doc/fr/reviews.md) | Les responsables, l'attestation de chaque langue, les rappels, les données personnelles. |
| [Embargo et expiration](doc/fr/dates.md) | Les deux dates, les actions, ce que voit le public, les contenus supprimés. |
| [Twig](doc/fr/twig.md) | Les gabarits et ce qu'envoient leurs formulaires. |
| [Stockage](doc/fr/storage.md) | La table et sa migration. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut remplacer ou ajouter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Ce que couvrent les tests, et comment une application écrit les siens. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/content-expiry
```

```php
use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;

$page = Publication::of(ContentReference::of('article', '42'), 'en');

// Expires at the end of the year, and is taken offline then.
$planner->expireAt($actor, $page, new DateTimeImmutable('2027-01-01 00:00', new DateTimeZone('America/Toronto')), 'unpublish');

$state = $freshness->of($page);
echo $state->status->value; // "current"
```

## Prérequis

PHP 8.5 ou une version plus récente, et `phil/content-bundle`. `phil/scheduled-transitions-bundle` applique les dates.
Les gabarits sont dessinés avec le traducteur de Symfony et les composants de `phil/ux-kit-bundle`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).

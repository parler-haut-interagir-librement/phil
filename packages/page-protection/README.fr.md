<!-- phil-dev source-sha256=41c294dbc733961de6b3e8d2b57bc4d4eda612b629afc6668eefed5fe3183ff4 -->
# phil/page-protection

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/page-protection/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/page-protection)

**Tenir les vandales loin d'une page : protéger la modification, le déplacement, la suppression ou la création, chacun
à son niveau, avec une raison, une fin, un journal et une cascade vers les pages incluses.**

phil/page-protection gèle une page pendant une guerre d'édition, empêche qu'une page d'accueil soit renommée ou
supprimée, ou qu'un titre soit créé de nouveau. Comme dans MediaWiki, chaque **geste** — modifier, déplacer, supprimer,
créer un titre — a sa propre protection et son propre niveau, au plus une par page et par geste ; protéger de nouveau la
change. Chaque protection a une **raison**, obligatoire, et peut avoir une **fin** : elle tient de son début, inclus, à
sa fin, exclue, et la purge la retire une fois échue. Chaque changement va au **journal** — protégée, changée, levée,
échue.

Les **niveaux sont des règles** de `phil/rules`, lues sur les types de conditions de `phil/content-access` : une
semi-protection demande un niveau de confiance tenu comme fonctionnalité (`trust:2`), une protection complète un rôle,
une page gardée aux soutiens une adhésion ou un abonnement. Le catalogue tient de 1 à 32 niveaux, **classés par leur
ordre** seul, jamais par un nombre.

Chaque protection qui tient est passée, la plus stricte d'abord : un administrateur peut échouer un niveau plus souple
dont la règle demande autre chose. La décision montre la protection qui arrête la personne, ou la plus stricte quand
elle passe — « protégée, mais vous pouvez modifier ». Une protection de la modification peut **cascader** vers les
pages que sa page inclut : la décision suit les pages qui incluent jusqu'à 8 niveaux et 256 pages, chaque page une fois
même en boucle, et lit leurs protections avec celles de la page en un seul appel au magasin.

Sûr par défaut : un niveau retiré du catalogue est plus strict que tout autre, et sa protection refuse tout le monde
jusqu'à ce qu'une personne du niveau le plus strict la change ou la lève. Personne n'écarte les autres de ce qu'il ne
peut pas faire lui-même : protéger demande de passer le niveau des personnes qui protègent, le niveau posé et le niveau
de la protection en place.

C'est une bibliothèque PHP simple sur `phil/content-access`, `phil/rules`, `psr/clock` et `psr/event-dispatcher`. La
lecture d'une page reste à `phil/content-access` ; les modifications qui attendent une relecture relèvent de
`phil/suggested-edits`.

## État

| Partie | État |
|---|---|
| Une protection par page et par geste : modifier, déplacer, supprimer, créer un titre | Implémenté et testé |
| Des niveaux qui sont des règles sur les conditions de l'accès au contenu, classés par leur ordre | Implémenté et testé |
| Raison obligatoire, fin facultative, journal de chaque changement, purge des échues par lots | Implémenté et testé |
| Chaque protection qui tient passée, la plus stricte d'abord ; chaque niveau évalué une fois par décision | Implémenté et testé |
| Cascade de la modification vers les pages incluses, 8 niveaux et 256 pages, lues en un appel | Implémenté et testé |
| Les niveaux retirés refusent tout le monde ; personne ne protège au-delà de ce qu'il passe | Implémenté et testé |
| Événements PSR-14 aux identifiants seuls ; effacement d'un membre par un remplaçant | Implémenté et testé |
| Magasin, journal et inclusions en mémoire | Implémenté et testé |
| Un magasin Doctrine, un journal vers `phil/audit-bundle`, un catalogue en YAML, un bundle Symfony | Pas écrit |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, la construction des services. |
| [Protéger des pages](doc/fr/protection.md) | Gestes, niveaux, décider, protéger, lever, la cascade, le journal, la purge. |
| [Points d'extension](doc/fr/extension-points.md) | Les ports et arguments qu'une application choisit ou remplace. |
| [Tests](doc/fr/testing.md) | Les tests et le banc du paquet, et comment tester du code qui protège. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/page-protection
```

```php
use DateTimeImmutable;
use Phil\ContentAccess\Entitlement\InMemoryEntitlements;
use Phil\ContentAccess\Viewer;
use Phil\PageProtection\Gesture;
use Phil\PageProtection\InMemoryJournal;
use Phil\PageProtection\InMemoryProtectionStore;
use Phil\PageProtection\Level;
use Phil\PageProtection\Levels;
use Phil\PageProtection\ProtectionDecider;
use Phil\PageProtection\Protections;
use Phil\Rules\Condition\Leaf;
use Symfony\Component\Clock\NativeClock;

$levels = new Levels(
    Level::of('autoconfirmed', new Leaf('access.feature', ['feature' => 'trust:2'])),
    Level::of('sysop', new Leaf('access.role', ['roles' => ['admin']])),
);
$store = new InMemoryProtectionStore();
$entitlements = new InMemoryEntitlements();
$clock = new NativeClock();

$protections = new Protections($store, new InMemoryJournal(), $levels, $entitlements, $clock);
$protections->protect('page:42', Gesture::Edit, 'autoconfirmed', 'Edit war', Viewer::member('member-1', ['admin']), new DateTimeImmutable('+7 days'));

$decision = new ProtectionDecider($store, $levels, $entitlements, $clock)->decide('page:42', Gesture::Edit, Viewer::member('member-2'));
$decision->allowed;            // false: member-2 holds no trust level
$decision->protection?->reason; // "Edit war"
```

## Prérequis

PHP 8.5 ou une version plus récente avec `ext-mbstring`, `phil/content-access`, `phil/rules`, `psr/clock` et
`psr/event-dispatcher`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).

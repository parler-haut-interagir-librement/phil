<!-- phil-dev source-sha256=2f50355017456313dd45cd7441fa81106d353062e31cc11da46ee7340814e9ab -->
# phil/trust-levels

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/trust-levels/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/trust-levels)

**Les membres gagnent des droits à mesure qu'ils montrent leur fiabilité, sans jamais voir de score : des niveaux
atteints par leur activité, gardés avec une marge et un délai de grâce, fixés à la main au besoin, et qui ouvrent des
privilèges comme publier des liens, créer un groupe, masquer un contenu jusqu'à ce que la modération l'examine, ou
parler sous un pseudonyme que la modération peut toujours lever.**

phil/trust-levels donne à une application — une communauté, une plateforme de cours, un club — les niveaux de
confiance d'un forum, sans le karma. Une **échelle** liste les niveaux du niveau d'entrée vers le haut, ce qui mène à
chacun et ce qui le garde ; les **privilèges** s'ouvrent à un niveau et au-dessus. Les niveaux ont un nom et ne sont
jamais numérotés à l'écran : le membre voit ce qu'il peut faire, pas un compteur à courir après.

L'application donne l'**activité** du membre — sa date d'inscription et les comptes des actes qu'elle mesure, comme les
contributions approuvées ou les signalements retenus — et demande une évaluation. Le membre monte dès que les exigences
sont remplies, de plusieurs niveaux à la fois. Un niveau qui n'est plus gardé l'est encore pendant un **délai de
grâce**, puis il est perdu au profit du plus haut niveau encore gardé ; des seuils plus bas pour garder un niveau que
pour l'atteindre empêchent un membre près d'un seuil de le perdre et de le regagner à chaque évaluation. Un nouveau
venu est présenté comme tel pendant quelques jours. Un modérateur **accorde** un niveau, un plancher sous lequel
l'activité ne fait jamais descendre le membre, ou **restreint** un membre, un plafond appliqué sur-le-champ, chaque fois
avec sa raison.

Chaque changement dit quels privilèges il a ouverts et fermés, pour que l'application annonce « vous pouvez maintenant
publier des liens » ou explique une perte, et il est distribué comme un événement PSR-14.

Les membres de confiance peuvent porter un **pseudonyme** par contexte : une empreinte à clé qui reste la même dans un
cours ou un forum et qu'on ne peut pas relier d'un contexte à l'autre. La modération est avisée la première fois que
chacun est porté, et en lève un avec une raison, chaque fois distribuée pour le journal d'audit.

C'est une bibliothèque PHP simple, fondée sur `psr/clock` et `psr/event-dispatcher`. Les niveaux et les pseudonymes
vivent dans des dépôts de données derrière deux interfaces, en mémoire pour les tests et les scripts. Elle ne lit que
les actes, jamais ce qu'un membre lit, ne garde aucun état entre les appels et s'exécute dans un *worker*. Les pages
relèvent de l'application ; dans Symfony, `phil/trust-levels-bundle` apporte l'échelle depuis la configuration, les
tables de base de données, les évaluations planifiées et les membres de confiance qui masquent pour la modération.

## État

| Partie | État |
|---|---|
| Échelles de niveaux nommés et de privilèges, construites ou lues depuis la configuration, avec bornes et une cible de fuzzing | Implémenté et testé |
| Exigences sur les comptes d'actes et l'ancienneté du compte, pour atteindre et pour garder un niveau | Implémenté et testé |
| Évaluation : montées de plusieurs niveaux, marges, délais de grâce, chutes vers le plus haut niveau gardé | Implémenté et testé |
| Octrois comme planchers, restrictions comme plafonds, levées, chacun avec qui, pourquoi et quand | Implémenté et testé |
| Changements avec les privilèges ouverts et fermés, distribués comme événements ; nouveaux venus | Implémenté et testé |
| Pseudonymes par contexte pour les membres de confiance, consignés, levés avec une raison et journalisés | Implémenté et testé |
| Dépôts de données en mémoire | Implémenté et testé |
| Un bundle Symfony : services depuis la configuration, dépôts Doctrine, évaluations planifiées, adaptateur de modération | Dans `phil/trust-levels-bundle` |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, la construction des services. |
| [Niveaux](doc/fr/levels.md) | L'échelle et son format, les exigences, l'évaluation, les délais de grâce, les nouveaux venus, les niveaux fixés à la main, les changements. |
| [Privilèges](doc/fr/privileges.md) | Vérifier un privilège, les privilèges par défaut, créer un groupe, masquer un contenu pour la modération. |
| [Pseudonymes](doc/fr/pseudonyms.md) | Les identifiants par contexte, le privilège, la levée avec une raison, le journal. |
| [Points d'extension](doc/fr/extension-points.md) | Les ports, les événements et les arguments qu'une application choisit ou remplace. |
| [Tests](doc/fr/testing.md) | Les tests du paquet, sa cible de fuzzing et son banc d'essai, et comment tester du code qui vérifie la confiance. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/trust-levels
```

```php
use Phil\TrustLevels\Activity;
use Phil\TrustLevels\InMemoryTrustStore;
use Phil\TrustLevels\Privilege;
use Phil\TrustLevels\TrustLadder;
use Phil\TrustLevels\TrustLevels;
use Symfony\Component\Clock\NativeClock;

$trust = new TrustLevels(TrustLadder::default(), new InMemoryTrustStore(), new NativeClock());

$change = $trust->evaluate('member-7', new Activity($joinedAt, ['approved_contributions' => 3]));
// $change->to === 'basic', $change->unlocked === ['post_links', 'post_images']

$trust->allows('member-7', Privilege::POST_LINKS);   // true
$trust->allows('member-7', Privilege::CREATE_GROUP); // false until the level "member"
```

## Prérequis

PHP 8.5 ou une version plus récente, avec `ext-mbstring`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).

<!-- phil-dev source-sha256=52f74e4e13dcdc0848065078641c39fadf7740a6ae97a19c88938f4394469712 -->
# phil/account-lifecycle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/account-lifecycle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/account-lifecycle)

**Avertir les comptes inactifs, puis les supprimer après un juste préavis : deux ans et soixante jours par défaut,
rappels, lien de maintien en un clic, exemptions.**

phil/account-lifecycle évite qu'une application garde des comptes que personne n'utilise. Un compte inactif depuis la
durée que fixe la **politique** — deux ans par défaut — est **averti** ; il est **effacé** à la fin de son
**préavis** — soixante jours par défaut —, compté depuis l'avertissement réellement parti, jamais depuis le moment où
il était dû : une tâche en retard n'ampute rien du préavis. Jusqu'à 8 **rappels** partent avant l'effacement, du plus
loin au plus proche — trente et sept jours avant, par défaut ; les rappels qu'une tâche a manqués sont sautés pour le
plus proche. La politique peut **désactiver** le compte quelque temps avant l'effacement.

L'activité s'entend au sens large — une connexion, un appel d'API, un achat —, telle que la lit la source des comptes
de l'application. Toute activité postérieure à l'avertissement, un **lien de maintien** suivi, une **exemption** qui
commence ou une relation reprise ramène le compte, même passé sa date d'effacement, tant que l'effacement n'a pas
commencé. Le lien de maintien fonctionne en un clic, sans connexion : son jeton est un HMAC lié au compte et à la seconde
de son avertissement, sous des clés tournantes, et un lien suivi deux fois ne garde le compte qu'une fois.

Sûr par défaut : l'effacement **supprime** le compte, sauf si la politique demande à l'effaceur de l'anonymiser, et le
paquet ne dit jamais le résultat anonymisé — cela dépend du processus consigné de l'application. Les comptes de service,
les administrateurs et les comptes qui paient restent dehors par des règles d'exemption ; un enfant et les personnes qui
en répondent partagent leur activité — un répondant actif garde l'enfant, un enfant actif garde ses répondants —, et
chacun suit le cycle de vie avec le préavis entier une fois l'autre côté inactif ou parti. Un compte qu'aucun avis ne
peut joindre suit son chemin **en silence**, sauf si une relation a pris fin — il est alors averti quand même, après un
préavis plus long si la politique en fixe un. Chaque action a lieu avant l'enregistrement de son état, à la révision
lue : un échec répète l'action à la tâche suivante, il ne la saute jamais.

C'est une bibliothèque PHP pure sur `ext-sodium`, `psr/clock`, `psr/event-dispatcher` et `psr/log`. L'application branche ses
comptes, ses avis, ses effaceurs — ceux de `phil/privacy-bundle`, par exemple — et sa désactivation par des ports.

## État

| Partie | État |
|---|---|
| Politique : inactivité, préavis, jusqu'à 8 rappels, désactivation facultative, mode d'effacement, préavis plus long après une relation | Implémenté et testé |
| Décision pure : préavis depuis l'avertissement réel, rappels manqués sautés, réactivation jusqu'à l'effacement | Implémenté et testé |
| Comptes silencieux sans contact vérifié, avertis quand même après la fin d'une relation | Implémenté et testé |
| Exécuteur : états dus puis comptes inactifs par pages de 100, borné, chaque compte une fois, un rapport | Implémenté et testé |
| Action avant l'état, enregistré à la révision lue ; un échec est rejoué, jamais sauté | Implémenté et testé |
| Jetons de maintien : HMAC-SHA-256 sous contexte, clés tournantes vérifiées en temps constant, 395 caractères au plus | Implémenté et testé |
| Ports pour les comptes, les états, les avis, l'effacement, la désactivation et les exemptions ; magasin d'états en mémoire | Implémenté et testé |
| Activité partagée entre le compte d'un enfant et ceux de ses répondants (`SharedGuardianActivity`) | Implémenté et testé |
| Événements PSR-14 à identifiants seulement | Implémenté et testé |
| Un magasin Doctrine, un bundle Symfony (commande, tâche planifiée, route du lien de maintien, gabarits d'avis) | Pas écrit |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, la construction de l'exécuteur. |
| [Le cycle de vie](doc/fr/lifecycle.md) | La politique, la décision, l'exécuteur, le lien de maintien, les événements. |
| [Points d'extension](doc/fr/extension-points.md) | Les ports qu'une application implémente, et ce que chacun doit garantir. |
| [Tests](doc/fr/testing.md) | Les tests du paquet, sa cible de fuzz et son banc, et comment tester le code qui l'emploie. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/account-lifecycle
```

```php
use Phil\AccountLifecycle\ExemptTags;
use Phil\AccountLifecycle\InMemoryLifecycleStateStore;
use Phil\AccountLifecycle\KeepAliveTokens;
use Phil\AccountLifecycle\Lifecycle;
use Phil\AccountLifecycle\LifecyclePolicy;
use Phil\AccountLifecycle\LifecycleRunner;
use Symfony\Component\Clock\NativeClock;

$runner = new LifecycleRunner(
    new Lifecycle(new LifecyclePolicy()),   // two years, then sixty days' notice, reminders at 30 and 7 days
    $accounts,                              // your AccountSourceInterface
    new InMemoryLifecycleStateStore(),
    $notices,                               // your NoticeSenderInterface
    $eraser,                                // your EraserInterface
    new KeepAliveTokens([$signingKey]),     // 32 bytes or more
    new NativeClock(),
    exemptions: [new ExemptTags('service', 'admin', 'paying')],
);

$report = $runner->run();                   // from a scheduled task
$runner->process($accountId);               // after a sign-in
$runner->keepAlive($token);                 // from the keep-alive page, on POST
```

## Prérequis

PHP 8.5 ou une version plus récente avec `ext-sodium`, `psr/clock`, `psr/event-dispatcher` et `psr/log`.

`phil/ddd` 0.1, sans cadre, donne aux erreurs du domaine le `DomainError` par lequel une application les attrape, et
aux événements leur `DomainEvent`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).

<!-- phil-dev source-sha256=9c5c10c3d19b36e59e9d9ffc02defa573ba5d5d9646ac1f7a6de67d4d80dbc5a -->
# phil/delegated-accounts

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/delegated-accounts/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/delegated-accounts)

**Délégations datées d'un compte à un autre, d'un parent pour un mineur ou d'une collègue à l'accueil : droits exacts,
vérifiés au moment d'agir, comptes pour lesquels une session agit, et délégations qui finissent pendant un quart.**

phil/delegated-accounts est une bibliothèque PHP simple.

Un parent gère le compte de son jeune enfant ; une bénévole vend des billets à l'accueil pour la soirée ; un adjoint
répond au courrier d'un organisme. Chacun agit pour un autre compte, et chacun reste nommé en le faisant : une
délégation est un lien déclaré entre deux comptes, jamais une personnification qui efface qui a agi. Un fournisseur
d'identité la lit pour mettre la revendication `act` de la RFC 8693 dans ses jetons, et une piste d'audit garde à la
fois l'acteur et le sujet.

Une délégation court d'un début à une fin, ou sans fin, et nomme les droits exacts qu'elle transmet. La personne qui
l'accorde ne transmet que des droits qu'elle détient, et apprend lesquels lui manquent. Payer et effacer le compte
restent au titulaire, sauf si l'octroi les nomme. Une action est vérifiée sur son droit exact au moment où elle se
fait ; un motif comme `orders.*` sert seulement à lister ce qu'on affiche.

Une session passe à un compte qu'une délégation permet, et en revient ; chaque maillon de la chaîne est revérifié à
chaque appel, si bien qu'une délégation révoquée ou finie ramène la session au compte connecté. La délégation d'un
tuteur ne tient que tant que l'application dit que le sujet est mineur, et prend fin le jour de sa majorité : le
compte reste le sien, avec ses données.

Avant un quart, la responsable voit quels accès finissent pendant celui-ci, pour que quelqu'un prenne la relève à
temps ; ensuite, les délégations expirées et révoquées forment l'historique. Une délégation dont la source n'a pas
donné de fin est montrée comme telle et ne tient jamais, plutôt que d'être lue comme une délégation sans fin.

La bibliothèque ne garde aucun état et ne lit aucune horloge : l'application lui donne les magasins, les âges et le
moment.

## État

| Partie | État |
|---|---|
| `Delegation` : un compte qui agit pour un autre, avec des droits exacts, d'un début à une fin | Implémenté |
| `DelegatedAccounts` : accorder, révoquer, vérifier un droit, la chaîne `act` d'une session | Implémenté |
| Tuteurs : le compte d'un mineur seulement, remis à la majorité | Implémenté |
| Les délégations qui finissent pendant un quart, et l'historique de celles qui ont pris fin | Implémenté |
| `Rights` : noms exacts, droits qui manquent à qui accorde, motifs pour l'affichage | Implémenté |
| Les magasins en mémoire, pour les tests | Implémenté |
| Les magasins Doctrine et l'intégration Symfony | Implémenté dans `phil/delegated-accounts-bundle` |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis et l'installation. |
| [Utilisation](doc/fr/usage.md) | Accorder une délégation, changer de compte, la revendication `act`, les tuteurs et les quarts. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut remplacer ou ajouter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du paquet. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |
| [Mise à niveau](doc/fr/upgrading.md) | D'une version à la suivante. |

## Démarrage rapide

```sh
composer require phil/delegated-accounts
```

```php
use Phil\DelegatedAccounts\DelegatedAccounts;
use Phil\DelegatedAccounts\Delegation;
use Phil\DelegatedAccounts\DelegationKind;

$accounts = new DelegatedAccounts($delegationStore, $actingStore, $minors);

$accounts->grant(
    Delegation::until('d-42', DelegationKind::Assistant, 'camille', 'front-desk', ['tickets.sell'],
        $startsAt, $endsAt, grantedBy: 'manager', grantedAt: $now),
    grantorRights: $rightsOfTheManager,
);

$accounts->switchTo($sessionId, 'camille', 'front-desk', $now);
$accounts->may('camille', 'front-desk', 'tickets.sell', $now);
```

## Prérequis

PHP 8.5 ou une version plus récente.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).

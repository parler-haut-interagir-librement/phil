<!-- phil-dev source-sha256=5a40ccd200068061bf45aa0a183cd610106df57ad7c1db96886c16a85a9ecd43 -->
# phil/secrets-rotation

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/secrets-rotation/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/secrets-rotation)

**Fait tourner les secrets d'une application en quatre étapes rejouables sur des anneaux de clés ordonnés : la clé
courante signe, les autres vérifient jusqu'à leur retrait ou leur compromission.**

phil/secrets-rotation garde chaque secret d'une application — le secret du cadriciel, la clé des liens signés, des
témoins « se souvenir de moi », des messages signés, des recherches à clé — sous forme d'**anneau de clés** : la clé
courante, une clé en scène, les précédentes de la plus récente à la plus vieille, et une clé en attente. La première
signe ; toutes les autres sauf celle en attente vérifient. `materials()` donne cette liste ordonnée, celle que lisent le
secret d'un cadriciel et ses replis, pour qu'une rotation ne déconnecte jamais personne d'un coup.

Chaque secret est déclaré une fois dans un **inventaire** : quand ses clés précédentes se retirent, à quelle fréquence il
tourne, combien de temps une clé en scène met à atteindre chaque instance, comment son matériau est produit, ce qu'une
rotation casse, et qui vérifie une clé avant qu'elle signe. `Rotator` le fait tourner en quatre étapes, comme AWS
Secrets Manager — **créer** une clé en attente, la **mettre en scène** là où elle sert, la **tester**, la **promouvoir**
—, puis **retire** les clés précédentes dont la politique le dit : tout de suite, après une fenêtre, une fois que ce
qu'elles chiffraient est chiffré de nouveau, ou jamais. Chaque étape lit l'anneau et l'enregistre à la révision lue,
pour qu'une étape rejouée par une file ou lancée par deux processus ne s'applique qu'une fois. `advance()` prend chaque
étape due, pour une tâche quotidienne.

Un secret qui a fui est **compromis** : une autre clé signe tout de suite, sans délai, et la clé compromise reste dans
l'anneau pour de bon, une clé précédente qui ne signe ni ne vérifie plus jamais. `status()` et `report()` disent l'âge
de chaque secret, si sa rotation est due ou en retard, et sa rotation en vol, pour une alerte sur un secret trop vieux.

`KeyRingHmac` signe sous la clé courante et vérifie sous chaque clé qui vérifie, en temps constant, et donne les hachages
d'une valeur sous chaque clé pour une recherche à clé, `WHERE hash IN (…)`. Les anneaux sont gardés en mémoire ou dans
des fichiers écrits de façon atomique, lisibles par leur seul propriétaire.

C'est une librairie PHP pure sur `ext-sodium`, `psr/clock` et `psr/event-dispatcher`.

## État

| Partie | État |
|---|---|
| Un inventaire de 256 secrets au plus, chacun avec sa politique, sa cadence, son délai de propagation, son générateur, son impact et ses testeurs | Implémenté et testé |
| Des anneaux de clés ordonnés : courante, en scène, précédentes, en attente ; 32 clés au plus, 24 pour commencer une rotation, une rotation en vol | Implémenté et testé |
| Quatre étapes rejouables enregistrées à la révision lue, puis le retrait ; `advance()` pour une tâche quotidienne | Implémenté et testé |
| Retrait tout de suite, après une fenêtre, après un rechiffrement, ou jamais | Implémenté et testé |
| Compromission d'une clé ou d'un anneau entier, d'un secret ou de tous | Implémenté et testé |
| État et rapport : âge, dû, en retard, rotation en vol, prochain retrait, clés compromises | Implémenté et testé |
| `KeyRingHmac` : vérification en temps constant, recherches à clé, observateur des clés précédentes | Implémenté et testé |
| Magasins en mémoire et en fichiers ; un document JSON borné à 256 Kio, passé au fuzz | Implémenté et testé |
| Commandes Symfony, tâche planifiée, processeur de variables d'environnement, testeurs pour les signataires de Symfony | Pas écrit |
| Magasins sur un coffre ou un gestionnaire de secrets infonuagique | Pas écrit |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis, installation, construction de l'inventaire et du rotateur. |
| [Faire tourner](doc/fr/rotating.md) | L'inventaire, l'anneau de clés, les quatre étapes, le retrait, `advance()`, la compromission, l'état. |
| [Signer et garder](doc/fr/signing.md) | `KeyRingHmac`, les matériaux donnés à un cadriciel, les magasins et leur document. |
| [Points d'extension](doc/fr/extension-points.md) | Les ports et les arguments qu'une application choisit ou remplace. |
| [Mise à niveau](doc/fr/upgrading.md) | Quoi changer d'une version à la suivante. |
| [Tests](doc/fr/testing.md) | Les tests du paquet, sa cible de fuzz et son banc, et comment tester du code qui fait tourner. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/secrets-rotation
```

```php
use Phil\SecretsRotation\Inventory;
use Phil\SecretsRotation\KeyRingHmac;
use Phil\SecretsRotation\RetirementPolicy;
use Phil\SecretsRotation\Rotator;
use Phil\SecretsRotation\SecretDefinition;
use Phil\SecretsRotation\Store\FileKeyRingStore;

$inventory = new Inventory(
    new SecretDefinition(
        'remember-me',
        RetirementPolicy::after(new DateInterval('P90D')),
        maxAge: new DateInterval('P30D'),
        propagation: new DateInterval('PT10M'),
        impact: 'Members signed in by a cookie older than 90 days sign in again.',
    ),
);
$rotator = new Rotator($inventory, new FileKeyRingStore('/var/lib/app/keys'), $clock, $dispatcher);

$rotator->advance('remember-me'); // [Step::Initialized] the first day, then each step when it is due

$hmac = new KeyRingHmac($rotator->ring('remember-me'));
$signature = $hmac->sign($token);
$hmac->verify($token, $signature); // true under the current key, the staged one or a previous one
```

## Prérequis

PHP 8.5 ou une version plus récente, avec `ext-sodium`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).

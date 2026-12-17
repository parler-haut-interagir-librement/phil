<!-- phil-dev source-sha256=36ac6b800902b85c3105c01aa1491e25f73890714183477957eda0c64ba664c6 -->
# phil/share-links

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/share-links/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/share-links)

**Liens nommés et révocables vers une ressource ou sa branche, avant ou après sa mise en ligne : jetons à clé dans le
chemin, mot de passe facultatif, expiration par défaut, visites comptées sans garder d'adresse, et alerte passé un
seuil.**

phil/share-links est une bibliothèque PHP simple.

Une ébauche part chez une journaliste avant sa sortie ; un dossier de presse va à quelques testeurs ; un guide et ses
chapitres s'ouvrent à un partenaire ; un tableau de bord est montré à un conseil. Chacun est partagé par un lien qui
porte un nom, pour que le propriétaire sache qui a reçu quoi : « Presse, quotidien du matin » ou « Testeurs bêta ».
Un lien ouvre une ressource en lecture seule, et ses descendants seulement si on le demande. Il ne dépend pas de ce
que la ressource soit non publiée : il continue de fonctionner une fois la ressource en ligne.

Le jeton fait 32 octets aléatoires, prévu pour le chemin de l'adresse plutôt que sa chaîne de requête, que gardent
les journaux et la mesure d'audience. Seul son hachage à clé est conservé, lié à l'ouverture d'un lien : une copie de
la base de données n'ouvre rien, et le jeton ne vaut rien ailleurs. Un lien expire après 30 jours, sauf si son
propriétaire donne une autre date ou demande un lien qui n'expire jamais. Un mot de passe peut s'ajouter ; il n'est
gardé que sous forme de hachage, et un visiteur qui ne l'a pas n'apprend ni ce que couvre le lien ni si le partage a
été désactivé.

Les visites sont comptées au total et par visiteurs distincts du jour, d'après une empreinte sous un sel tiré chaque
jour puis oublié : aucune adresse n'est gardée. Passé un seuil choisi par le propriétaire, il est averti une fois,
car un lien privé ouvert plus que prévu a sans doute été transmis. Le propriétaire révoque un lien quand il veut ;
désactiver le partage d'un conteneur ferme chaque lien qu'il contient, jusqu'à ce qu'on le réactive.

La bibliothèque ne garde aucun état et ne lit aucune horloge : l'application lui donne les magasins, sa hiérarchie et
le moment.

## État

| Partie | État |
|---|---|
| `ShareLink` : un lien nommé vers une ressource ou sa branche, avec son expiration, son mot de passe et son seuil | Implémenté |
| `ShareLinks` : créer, ouvrir, révoquer, lister les liens d'une ressource | Implémenté |
| Jetons à clé dans le chemin, liés à l'ouverture d'un lien | Implémenté |
| Les visites comptées sans garder d'adresse, et l'alerte passé un seuil | Implémenté |
| Le partage désactivé pour un conteneur | Implémenté |
| Les en-têtes d'une page partagée | Implémenté |
| Les magasins en mémoire, pour les tests | Implémenté |
| Les magasins Doctrine, les routes, la page de gestion et l'intégration Symfony | Prévu, dans phil/share-links-bundle |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis et l'installation. |
| [Utilisation](doc/fr/usage.md) | Créer un lien, l'ouvrir, les mots de passe, les branches, les visites et les alertes, la révocation. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut remplacer ou ajouter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du paquet et sa cible de fuzz. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/share-links
```

```php
use Phil\ShareLinks\SharedResource;
use Phil\ShareLinks\ShareLinks;
use Phil\ShareLinks\TokenHasher;

$links = new ShareLinks($linkStore, $visitStore, $dailySalts, new TokenHasher($secret));

$issued = $links->create('l-1', 'Press, morning daily', new SharedResource('document', '42'), 'owner', $now);
// Show the address ending in /s/{$issued->token} once, then forget the token.

$opening = $links->open($tokenFromThePath, new SharedResource('document', '42'), $now, visitor: $visitor);
$opening->isGranted();
```

## Prérequis

PHP 8.5 ou une version plus récente.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).

<!-- phil-dev source-sha256=108d970d0d37126611691df5fafde909519076bc395f2ef31e2306f75d978519 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/epub-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.7-alpha.

### Modifié

- Les dépendances de développement acceptent `phil/media-bundle` 0.9, la version mineure qu'ouvre sa branche principale,
  ainsi que 0.8.

## 0.1.6-alpha - 2026-12-29

### Sécurité

- [Le mode *worker* de FrankenPHP](doc/fr/messenger.md#le-mode-worker-de-frankenphp) demande FrankenPHP 1.14.3 ou plus
  récent en mode *worker* : ses notes énumèrent six failles, trois moyennes et trois basses, dont une dans le mode
  *worker*, sur les systèmes de fichiers qui ignorent la casse. La page nomme les deux qui s'évitent à l'installation,
  sans correctif dans le code.

## 0.1.5-alpha - 2026-12-26

### Sécurité

- Refuse `phil/media-bundle` avant la 0.8.0-alpha, sa dernière version de sécurité, quand il est installé ; les versions
  antérieures ne sont plus acceptées.

## 0.1.4-alpha - 2026-12-22

### Modifié

- Les dépendances de développement prennent `phil/media-bundle` 0.7, la version mineure publiée le 2026-12-18, et aucune
  plus ancienne.

### Sécurité

- [Le mode *worker* de FrankenPHP](doc/fr/messenger.md#le-mode-worker-de-frankenphp) demande FrankenPHP 1.14.2 ou plus
  récent en mode *worker* : cette version corrige treize failles, dont une haute, pour un `root` bâti d'une valeur du
  client, et trois dans le mode *worker*.

## 0.1.3-alpha - 2026-12-15

### Sécurité

- `MediaAssets` nomme une image ou une police de la médiathèque d'après le type trouvé dans ses octets,
  `images/<id>-photo.png` pour une image PNG envoyée sous `photo.php.jpg`, jamais d'après l'extension du nom sous
  lequel elle a été envoyée, et son nom est le nom sûr du média jusqu'à son premier point. Un chemin donné est toujours
  vérifié par `phil/epub`, qui refuse un chemin absolu ou qui sort du livre par `..` (zip slip).
- `DirectoryStorage` refuse un chemin sur un lecteur Windows, `C:/books/book.epub` ou `C:\book.epub`, comme il refuse
  un autre chemin absolu.

### Modifié

- Les dépendances de développement acceptent `phil/media-bundle` 0.5, la version mineure de sa branche principale, en
  plus de la 0.4.
- Les dépendances de développement acceptent `phil/media-bundle` 0.6, la version mineure qu'ouvre sa branche
  principale, en plus de la 0.4 et de la 0.5.

## 0.1.2-alpha - 2026-12-08

Documentation et développement seulement.

### Modifié

- [Messenger](doc/fr/messenger.md) recommande `messenger:consume --concurrency` pour les livres, qui sont des
  gestionnaires lents, maintenant que Symfony 8.2.0 ne fait plus vider par le parent un enfant qui est dans un
  gestionnaire (symfony/symfony#68459) ; elle explique le premier message de chaque groupe après chaque redémarrage, les
  connexions multipliées par la taille du bassin, des transports et des *workers* à part pour les messages lents et
  urgents, `--time-limit`, et `--memory-limit`, qui arrête aussi le parent au-delà de la limite.

- Les prérequis de développement acceptent `phil/media-bundle` 0.3, la version mineure de sa branche principale et
  aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.

### Sécurité

- [Le mode *worker* de FrankenPHP](doc/fr/messenger.md#le-mode-worker-de-frankenphp) demande FrankenPHP 1.14.1 ou plus
  récent en mode *worker*, un `worker` déclaré par son `file` sans règle `match`, un `root` fixe pour `php_server`, et
  `random_int()` ou `Random\Randomizer` plutôt que `mt_rand()`, `rand()` ou `shuffle()`, qu'un *worker* ne réensemence
  jamais.

## 0.1.1-alpha - 2026-11-18

### Modifié

- `phil/media-bundle` 0.2 est accepté à côté de 0.1.

## 0.1.0-alpha - 2026-11-13

### Ajouté

- `Epubs` : un livre écrit en octets ou gardé dans le stockage, et le livre qu'une source construit à partir d'un
  identifiant.
- `BookSource`, `#[AsBookSource]` et `BookSources` : les livres de l'application construits à partir d'un identifiant,
  enregistrés par nom, et `UnknownBookSource`.
- Le port `EpubStorage`, `DirectoryStorage`, qui refuse un chemin qui sort de son dossier, `MediaLibraryStorage`, qui
  garde chaque livre comme un média de `phil/media-bundle`, dans une collection quand elle est configurée, et
  `StorageFailed`.
- `PhilEpubBundle` et la configuration `phil_epub` : `temporary_directory`, `storage` (`directory` ou `media`, le
  dossier, la collection de médias) et `fonts` (obscurcissement, dossier, feuille de style).
- Le message Messenger `WriteEpub`, qui porte un nom de source, un identifiant et un chemin, `EpubHandler`, qui réessaie
  un échec qui peut passer, et l'événement `EpubStored`.
- La commande `phil:epub:write`, vers le stockage ou vers un fichier (`--output`).
- `EpubFonts`, les familles du dossier de polices de `phil/fonts-bundle` intégrées à un livre — le plus petit fichier de
  chaque style, obscurci quand c'est configuré, une feuille de style de leurs règles —, qui refuse avec
  `FontNotEmbeddable` un style dont la licence interdit l'intégration ou ne permet que les bitmaps ; `MediaAssets`, les
  médias de `phil/media-bundle` comme images, une couverture avec son texte de remplacement, ou des polices ;
  `RequiredServicesPass`, qui les retire quand leur bundle n'est pas activé.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.

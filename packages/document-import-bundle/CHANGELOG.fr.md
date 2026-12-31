<!-- phil-dev source-sha256=a693337a3ca0a91c0ff23bdca0a59df594038e60732b68b69f38350081adb25b -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/document-import-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.4-alpha.

### Modifié

- Les dépendances de développement acceptent `phil/media-bundle` 0.9, la version mineure qu'ouvre sa branche principale,
  ainsi que 0.8.

## 0.2.3-alpha - 2026-12-29

### Sécurité

- [Le mode *worker* de FrankenPHP](doc/fr/worker.md#le-mode-worker-de-frankenphp) demande FrankenPHP 1.14.3 ou plus
  récent en mode *worker* : ses notes énumèrent six failles, trois moyennes et trois basses, dont une dans le mode
  *worker*, sur les systèmes de fichiers qui ignorent la casse. La page nomme les deux qui s'évitent à l'installation,
  sans correctif dans le code.

## 0.2.2-alpha - 2026-12-26

### Modifié

- Accepte `phil/ujo` 0.4, la version mineure qu'ouvre sa branche principale, ainsi que 0.3.
- Exige `phil/document-import` 0.2.1-alpha ; les versions antérieures ne sont plus acceptées.

### Sécurité

- Refuse `phil/media-bundle` avant la 0.8.0-alpha, sa dernière version de sécurité, quand il est installé ; les versions
  antérieures ne sont plus acceptées.
- Refuse `phil/upload-scan-bundle` avant la 0.2.4-alpha, sa dernière version de sécurité, quand il est installé ; les
  versions antérieures ne sont plus acceptées.

## 0.2.1-alpha - 2026-12-22

### Modifié

- Exige `phil/document-import` 0.2, `phil/svg-sanitizer` 0.2 et `phil/ujo` 0.3, les versions mineures publiées le
  2026-12-18, et aucune plus ancienne.
- Les dépendances de développement prennent `phil/media-bundle` 0.7, la version mineure publiée le 2026-12-18, et aucune
  plus ancienne.

### Sécurité

- [Le mode *worker* de FrankenPHP](doc/fr/worker.md#le-mode-worker-de-frankenphp) demande FrankenPHP 1.14.2 ou plus
  récent en mode *worker* : cette version corrige treize failles, dont une haute, pour un `root` bâti d'une valeur du
  client, et trois dans le mode *worker*.
- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.2.0-alpha - 2026-12-16

`FilesystemPendingImports` refuse un répertoire ouvert à d'autres comptes.

### Modifié

- Les dépendances de développement acceptent `phil/media-bundle` 0.5, la version mineure de sa branche principale, en
  plus de la 0.4.
- Les dépendances de développement acceptent `phil/media-bundle` 0.6, la version mineure qu'ouvre sa branche
  principale, en plus de la 0.4 et de la 0.5.
- Exige `phil/ujo` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.
- Les dépendances de développement prennent `phil/upload-scan-bundle` 0.2, la version mineure publiée le 2026-12-15, et
  aucune plus ancienne.

### Sécurité

- `FilesystemPendingImports` refuse un répertoire qui accorde une permission à son groupe ou aux autres comptes, et crée
  chaque fichier en mode 0600 sous un nom temporaire avant de le renommer à sa place. Un répertoire créé d'avance avec un
  mode plus large laissait un autre compte local lire les fichiers qui attendent le *worker*, et un fichier était créé
  avec le mode du masque (*umask*), puis restreint : un compte qui l'ouvrait entre-temps continuait de lire ce qui y
  était écrit ensuite. Donnez le mode 0700 à `async.directory`. Voir
  [Où les fichiers attendent](doc/fr/worker.md#où-les-fichiers-attendent).
- Un fichier dont le nom n'est pas en UTF-8 ne laisse plus ses octets dans le répertoire des importations en attente :
  son nom et son format sont encodés avant toute écriture, et une écriture qui échoue retire ce qui a été écrit.
- Exige `phil/document-import` 0.1.3-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.1-alpha - 2026-12-08

Documentation et développement seulement.

### Modifié

- [Les importations sur un *worker*](doc/fr/worker.md) recommandent `messenger:consume --concurrency` pour les
  importations, qui sont des *handlers* lents, maintenant que Symfony 8.2.0 ne fait plus vider un enfant par le parent à
  l'intérieur d'un *handler* (symfony/symfony#68459) ; la page explique le premier message de chaque groupe après chaque
  redémarrage, les connexions multipliées par la taille du bassin, des transports et des *workers* séparés pour les
  messages lents et urgents, `--time-limit`, et `--memory-limit`, qui arrête aussi le parent au-delà de la limite.

- Les dépendances de développement acceptent `phil/media-bundle` 0.3, la version mineure de sa branche principale et
  aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.
- Les dépendances de développement demandent la dernière version mineure de chaque dépendance (`twig/twig` 3.31,
  `symfony/event-dispatcher-contracts` 3.8).
- Les dépendances de développement exigent `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable
  publiés le 2026-11-24.

### Sécurité

- [Le mode *worker* de FrankenPHP](doc/fr/worker.md#le-mode-worker-de-frankenphp) demande FrankenPHP 1.14.1 ou plus
  récent en mode *worker*, un `worker` déclaré par son `file` sans règle `match`, une `root` fixe pour `php_server`, et
  `random_int()` ou `Random\Randomizer` plutôt que `mt_rand()`, `rand()` ou `shuffle()`, qu'un *worker* ne réensemence
  jamais.
- Exige `phil/document-import` 0.1.2-alpha, qui n'accepte plus les versions de `phil/markup` antérieures à son correctif
  de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.1.0-alpha - 2026-11-20

### Ajouté

- Les services `DocumentImporter`, `DocumentExporter` et `SvgSanitizer`, l'importateur avec les limites, la table des
  styles et le stockage des médias configurés, l'exportateur avec la source des médias et le répertoire temporaire
  configurés, le nettoyeur avec la politique configurée.
- `PhilDocumentImportBundle` et la configuration `phil_document_import` : `media` — le stockage, `auto`, `library` ou
  `folder`, le préfixe du stockage par dossier, la collection de la médiathèque —, `formats` lus et écrits, `limits` —
  tailles une fois décodées, profondeur, objets d'un PDF —, `styles`, le bloc que devient chaque style de paragraphe, le
  titre du `report`, `scan` — `auto`, `on` ou `off` —, `async` — le transport, le répertoire ou le stockage des fichiers
  qui attendent le *worker* —, la source des médias et le répertoire temporaire d'`export`, et `svg` — les limites de
  taille, de profondeur et d'éléments, les images matricielles dans des adresses `data:`, l'animation et les schémas des
  liens —, chaque valeur vérifiée ; `phil/media-bundle` et `phil/upload-scan-bundle` trouvés par leur nom dans la liste
  des bundles du noyau.
- `DocumentImports` : importe seulement les formats acceptés, en refusant tout autre avant qu'un lecteur l'ouvre,
  refuse un téléversement plus grand que les limites avant de le lire et tout document plus grand qu'elles, Markdown et
  HTML compris, lit le format d'un téléversement d'après son nom client, remet chaque fichier au `DocumentScreening`
  avant son analyse, distribue `DocumentImported` avec le résultat, son rapport et le jeton d'une importation sur un
  *worker*, ajoute le rapport au document sous le titre configuré, accepte un fichier par sa taille et son format seuls
  avec `accept()`, donne le titre du rapport, et exporte seulement les formats acceptés.
- `UploadScanScreening` : chaque fichier inspecté par l'analyseur de `phil/upload-scan-bundle` sous le contexte
  `document_import` avant son analyse, un fichier infecté ou qui n'a pas pu être vérifié refusé avec `InvalidDocument`,
  enregistré quand ce bundle l'est.
- `DocumentImportQueue`, `ImportDocumentHandler` et le message `ImportDocument` : un fichier accepté sur-le-champ par sa
  taille et son format, gardé dans `PendingImports`, importé sur un *worker* Messenger à partir d'un message qui ne porte
  que son jeton, `DocumentImported` ou `DocumentImportFailed` distribué avec le jeton, le jeton libéré une fois que la
  bibliothèque a répondu et gardé pour le prochain essai sur toute autre erreur ; `ImportDocument` acheminé vers le
  transport configuré.
- `FilesystemPendingImports` : les fichiers qui attendent le *worker* dans un répertoire lisible par son propriétaire
  seulement, sous des jetons de 32 chiffres hexadécimaux aléatoires qui n'en sortent jamais.
- `@PhilDocumentImport/report.html.twig` : le rapport d'une importation comme fragment HTML, sous le titre configuré par
  la fonction Twig `document_import_report_title()`, ou un titre, un niveau de titre et un identifiant donnés.
- `MediaLibraryStore` : les images d'un document importé téléversées dans la médiathèque de `phil/media-bundle`, dans la
  collection configurée, créée la première fois, avec leur texte de remplacement, et affichées à l'adresse de la
  fermeture `phil_document_import.media_address`, l'URL de `media_url()` par défaut.
- La recette Flex dans `recipe/0.1` : le bundle enregistré et `config/packages/phil_document_import.yaml`, le stockage
  des médias et l'analyse laissés à `auto`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.

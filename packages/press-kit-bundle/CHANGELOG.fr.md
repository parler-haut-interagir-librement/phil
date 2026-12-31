<!-- phil-dev source-sha256=a523940f5922e4fea8c60d1fbf51b5410555350eceb68fb03ca010da589c329c -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/press-kit-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.1-alpha.

### Modifié

- Refuse `phil/share-links` avant la 0.2, sa version de sécurité, par un `conflict`.
- Demande `phil/media-bundle` 0.9, dont les stockages distinguent une panne d'un fichier absent.

### Corrigé

- Un dossier de presse n'est plus fait sans ses fichiers pendant une panne du stockage des médias : la panne est
  signalée.

## 0.1.0-alpha - 2026-12-26

### Ajouté

- Composer refuse les versions qui ont une vulnérabilité connue par `config.policy`, à la place de
  `roave/security-advisories`, qui ne s'installe plus sur une version de PHP sous son plancher de sécurité.
- `NewsArticles` et `ShownPressKit::newsArticles()` : les communiqués montrés, comme éléments `NewsArticle` de
  schema.org dans un seul graphe JSON-LD que `kit.html.twig` écrit après eux ; échappé pour qu'aucun communiqué ne
  puisse fermer son élément script, et jamais un communiqué sous embargo.
- `PressKit`, une trousse de presse trouvée par sa clé : une fiche de `Fact`, une description et son historique, les
  caractéristiques, les logos de `Logo` pour chaque `LogoVariant` avec leurs règles d'usage, les photos de `Photo`,
  les biographies de `Biography`, les communiqués de `PressRelease`, les citations de `Quote`, les prix, les liens de
  `Link` et les relations de presse ; chaque texte épuré, vérifié et borné, cent éléments par liste au plus,
  `InvalidPressKit` sinon.
- La langue des textes d'une trousse, facultative : marquée par `lang` sur la page et dans le JSON-LD.
- `PressRelease` garde sa date avec son décalage et son embargo en UTC, à la seconde ; `isOut()` dit s'il peut être lu.
- `PressKits` : une trousse montrée seulement une fois publiée, ses communiqués seulement une fois l'embargo passé,
  le plus récent d'abord ; un média seulement quand une trousse publiée le nomme ; `erasePerson()` retire les
  biographies d'une personne de chaque trousse.
- `PressKitArchive` : toute la trousse dans un fichier ZIP, `press-kit.md`, les communiqués, les logos, les photos et
  les portraits, un seul fichier à la fois en mémoire, refusée par `ArchiveFailed` au-delà de la taille permise ; `PressKitText` en écrit le Markdown, avec
  les intertitres que donne l'application.
- `DbalPressKitStore` dans la table `<prefix>kit`, ajoutée au schéma de l'ORM par `PressKitSchemaListener` ;
  `InMemoryPressKitStore` pour les tests.
- `MediaLibraryKitFiles` : les fichiers de `phil/media-bundle`, comme le public les reçoit, et `KitMedium`, leur taille,
  leur crédit et leur licence, écrits près de chaque fichier sur la page et dans `press-kit.md`.
- `PressKitController` et `config/routes.php` : la page d'une trousse, son archive et les fichiers de ses médias, 404
  pour une trousse non publiée ou un média qu'elle ne nomme pas ; une image affichée, tout autre fichier
  téléchargé sous une politique qui n'exécute rien.
- Les gabarits `@PhilPressKit/page.html.twig` et `@PhilPressKit/kit.html.twig`, et le domaine `phil_press_kit` en
  anglais et en français.
- La configuration `phil_press_kit` : magasin, connexion, préfixe de la table, gabarit, taille et intertitres de
  l'archive.
- La recette Flex `recipe/0.1`, avec les routes sous `/press`.
- La cible de fuzz `press-kit-document`, sur la lecture d'une trousse gardée.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.

<!-- phil-dev source-sha256=6d522380897fb6c599b453d28e2fd49afc83510065f848dcce71b86b7a4b3787 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/social-cards` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.4-alpha.

### Modifié

- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Sécurité

- `TagReader` donne des balises vides pour une page dont l'arbre prendrait trop de mémoire ou de temps, comme `HtmlGuard`
  de `phil/safe-http` 0.6.0-alpha, maintenant exigé, le dit avant l'analyse. Une page de 9 Kio sans `</head>`, 250
  éléments de mise en forme laissés ouverts avant 1 700 paragraphes, prenait 180 Mio et tuait le processus qui faisait
  l'aperçu d'un lien, ce qu'aucun `catch` ne voit ; des éléments imbriqués ou des attributs le retenaient des minutes.
  Une page en UTF-16 ou en ISO-2022-JP, dont les balises ne se comptent pas, donne aussi des balises vides.

## 0.1.3-alpha - 2026-12-22

### Modifié

- Exige `phil/url` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.
- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

## 0.1.2-alpha - 2026-12-01

### Sécurité

- Exige `phil/url` 0.1.2-alpha, qui lit un chemin comme un navigateur l'ouvre, pour que `..` et ses encodages ne
  franchissent plus un préfixe permis ; les versions antérieures ne sont plus acceptées.

## 0.1.1-alpha - 2026-11-20

Des cartes dessinées par ImageMagick, le texte de l'hébreu, de l'arabe et des écritures de l'Inde
façonné et disposé dans son sens quand ImageMagick est compilé avec libraqm. Une version corrective et non mineure :
rien ne change pour un site qui dessine ses cartes avec GD.

### Ajouté

- `ImagickCardRenderer` et `ImagickTextMeasure` : les cartes dessinées par `ext-imagick` dans la mise en page de
  `GdCardRenderer`, le texte façonné et disposé dans son sens quand ImageMagick est compilé avec libraqm — l'arabe lié et
  de droite à gauche, l'hébreu de droite à gauche, les signes vocaliques et les conjointes des écritures de l'Inde à leur
  place —, comme l'indique `ImagickCardRenderer::shapes()` ; un titre ou un sous-titre de droite à gauche aligné sur la
  marge de droite ; les images lues par le codeur de leur seul type ; un PNG opaque sans dates, les mêmes octets pour le
  même gabarit et le même contenu ; la version d'ImageMagick et libraqm dans `version()` ; un caractère absent de la
  police omis du dessin, sa largeur conservée. `ext-imagick` est suggérée. Testé avec ImageMagick 7.1 avec et sans
  libraqm.
- `TextDirection` : le sens de base d'un texte, d'après sa première lettre de sens fort, dans ses 1 024 premiers
  caractères.
- Le banc d'essai du dessin par ImageMagick, là où `ext-imagick` est installée.

## 0.1.0-alpha - 2026-11-12

### Ajouté

- `ShareMetadata` : le titre, la description, l'adresse canonique, l'image, le type, la langue et les langues de
  rechange, le site, l'auteur, les moments de publication et de modification, et les comptes sur X et le fédivers d'une
  page ; les textes ramenés sur une ligne et coupés, les adresses, les langues et les identifiants vérifiés ;
  `fromArray()` à partir des clés d'une configuration ou d'un gabarit. `ShareImage`, `ShareType` et `TwitterCard`.
- `MetaTags` et `MetaTag` : le lien canonique, la description, Open Graph, les balises `article:` d'un article, la carte
  de X et `fediverse:creator`, dans cet ordre, échappés pour le HTML.
- `CardTemplate`, `CardFont`, `CardImage` et `Color` : un gabarit déclaratif de cartes 1200×630 — couleur et image de
  fond, bande d'accent, logo, polices et couleurs du titre et du sous-titre, marge, tailles et lignes du titre —, ses
  polices lues par phil/fonts, ses images bornées, son empreinte faite d'empreintes plutôt que de chemins ;
  `fromArray()`.
- `CardContent`, `LineBreaker`, `TextFitter` et `FittedText` : le titre ajusté en coupant en deux l'intervalle de ses
  tailles, ses lignes coupées selon les règles de sa langue par ICU, un mot plus large que la carte coupé entre deux
  caractères, la fin coupée par des points de suspension à la plus petite taille.
- `CardRenderer`, `TextMeasure` et `CardStore`, les ports du dessin ; `GdCardRenderer` et `GdTextMeasure`, le dessin
  avec GD et FreeType, déterministe, en PNG opaque à la compression la plus forte.
- `CardGenerator`, `GeneratedCard` et `Fingerprint` : chaque carte dessinée une seule fois, sous une empreinte du moteur
  de rendu, du gabarit et du contenu ; `DirectoryCardStore`, écrit de façon atomique, et `InMemoryCardStore`.
- `TagReader` et `PageTags` : le titre, le lien canonique et les balises `<meta>` d'une page d'un autre site, bornés en
  octets, en balises, en valeurs et en longueurs ; `LinkPreview`, la carte d'un lien à partir d'eux ; `TagCheck`,
  `Finding` et `Severity`, ce qui manque ou est erroné.
- `LinkPreview` présente un lien sous l'adresse de la page lue : son `og:url` ou son lien canonique ne la remplace que
  sur le même hôte et le même port, pour qu'une page ne puisse pas se faire passer pour un autre site ; toute adresse lue
  dans une page, et toute adresse d'un aperçu gardé, passe par phil/url, qui refuse une adresse IP, `localhost` et des
  identifiants.
- `CardImage` refuse une image de plus de 16 777 216 pixels en tout, lue dans son en-tête avant que GD la décode.
- Les textes ramenés sur une ligne perdent leurs caractères de mise en forme invisibles, les contrôles du sens du texte
  en premier, sauf l'antiliant et le liant sans chasse.
- `LinkFinder` : les liens d'un texte brut, dans l'ordre et une seule fois, sans la ponctuation qui les suit ni une
  parenthèse ou un crochet fermant qu'ils n'ont pas ouvert, bornés en octets, en longueur et en nombre ; `first()`, le
  lien dont un message présente l'aperçu.
- `SocialCardsException`, `InvalidShareMetadata`, `InvalidCardTemplate` et `CardRenderingFailed`.
- Les bancs d'essai du dessin et du lecteur, et les cibles de fuzz du lecteur et de `LinkFinder`.
- La portée du dessin avec GD consignée : les écritures qu'il dessine, et celles qu'il ne peut pas façonner.
- `BoxFont`, la police de boîtes qu'écrivent les tests, avec les points de suspension et les guillemets qui manquent à la
  police de test.
- La documentation dans `doc/`, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.

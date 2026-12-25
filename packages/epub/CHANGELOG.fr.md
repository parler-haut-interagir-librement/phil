<!-- phil-dev source-sha256=4eb6fd374df3f19d12775089d0221f6174019200aa845810e0c7e444d46d0051 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/epub` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.1-alpha.

### Modifié

- Les dépendances de développement prennent `phil/ujo` 0.3, la version mineure publiée le 2026-12-18, et aucune plus
  ancienne.
- Les dépendances de développement acceptent `phil/ujo` 0.4, la version mineure qu'ouvre sa branche principale, ainsi
  que 0.3.

## 0.1.0-alpha - 2026-11-13

### Ajouté

- `Metadata`, `Identifier`, `IdentifierType`, `Creator` et `Direction` : le titre, la langue, l'identifiant unique et
  le moment de modification qu'exige EPUB, puis les créateurs et les collaborateurs avec les rôles MARC et les formes de
  tri, l'éditeur, la description, la date de publication, les sujets, les droits, la source, les autres identifiants —
  UUID, ISBN-13 avec son chiffre de contrôle, DOI, URN, propriétaire, précisés par la liste de codes ONIX 5 — et la
  direction du texte et des pages.
- `Accessibility`, `AccessMode`, `AccessibilityFeature` et `AccessibilityHazard` : les modes d'accès, les modes
  suffisants, les fonctionnalités, les dangers et le résumé de schema.org, la conformité et le certificateur d'EPUB
  Accessibility 1.1, les déclarations contradictoires refusées.
- `Chapter`, `LandmarkType`, `Asset`, `AssetKind` et `Cover` : des documents de contenu tirés de fragments de HTML avec
  leur titre, leur nom de fichier, leur repère, leur place dans la table des matières et dans l'ordre de lecture
  linéaire, leur langue, leur superposition média, leur mise en page, leur zone d'affichage et leur côté de double
  page ; des feuilles de style, des images et des polices dans les types de média de base d'EPUB lus à partir de leurs
  octets ; des fichiers audio et vidéo lus à partir de leurs octets, avec des solutions de repli du manifeste dont la
  chaîne se termine par un type de base pour l'audio, et des pistes de texte WebVTT ; l'image de couverture et son
  texte de remplacement.
- `MediaOverlay`, `Clip` et `Narration` : des superpositions média écrites comme des documents SMIL à côté de leurs
  chapitres, leurs éléments et leurs extraits audio vérifiés selon le livre, leurs durées, leurs narrateurs et leurs
  classes actives déclarés dans le document de paquetage.
- `Rendition`, `Layout`, `Viewport`, `Orientation`, `Spread` et `PageSpread` : les livres et les chapitres à mise en
  page fixe, la zone d'affichage de chaque page, l'orientation, la double page et le côté de la double page que prend
  chaque chapitre.
- `Book`, `TocEntry` et `NavigationLabels` : un livre comme valeur, sa table des matières construite à partir des
  titres jusqu'à une profondeur ou donnée, les mots de son document de navigation, son document de navigation dans
  l'épine ou non, la table des adresses de l'application, sa présentation, sa narration, et la table des matières
  EPUB 2 `toc.ncx` sur demande.
- La conversion du HTML purifié en documents de contenu XHTML : analysé comme du HTML5, écrit en XML avec SVG et MathML
  dans leur espace de noms, les scripts, les gestionnaires d'événements et ce que refuse XML écartés, les identifiants
  dédoublonnés, les titres et les marqueurs de saut de page trouvés et dotés d'identifiants.
- Les liens réécrits vers le chapitre qui contient leur cible, les ressources vérifiées selon les ressources du livre,
  l'audio et la vidéo distants déclarés, toute autre adresse écartée.
- `HtmlSplitter` : un fragment de HTML coupé en chapitres à ses titres de premier niveau.
- Le document de paquetage avec ses métadonnées, les métadonnées d'accessibilité complétées par ce que sait le
  rédacteur — les modes d'accès visuel et auditif, les fonctionnalités de navigation par page et d'audio synchronisé —,
  les métadonnées de présentation et de superposition média, le manifeste avec ses propriétés, ses solutions de repli
  et ses superpositions média, et l'épine avec ses propriétés ; le document de navigation avec sa table des matières,
  ses repères et sa liste des pages ; le document de couverture ; le conteneur ; l'obscurcissement des polices avec
  l'algorithme de l'IDPF et son `encryption.xml`.
- `EpubWriter` : l'archive ZIP avec l'entrée `mimetype` en premier et stockée sans compression, chaque entrée datée du
  moment de modification, écrite dans un fichier ou dans une chaîne par un fichier temporaire.
- `Ujo\UjoChapters` : un document UJO rendu par `phil/ujo` et coupé en chapitres, ses sauts de page numérotés comme des
  marqueurs de saut de page qui ouvrent le chapitre suivant.
- `EpubException`, implémentée par `InvalidBook` et `WriteFailed`.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.

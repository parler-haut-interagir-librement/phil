<!-- phil-dev source-sha256=d5799589841e8e0383d79d3f8fdf078941f534e5481961b86f348f1a9887e9e6 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/document-import` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.1-alpha.

### Modifié

- Accepte `phil/ujo` 0.4, la version mineure qu'ouvre sa branche principale, ainsi que 0.3.

### Sécurité

- Exige `phil/markup` 0.6.0-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.2.0-alpha - 2026-12-18

`Limits::$textBytes` borne le texte que montre un PDF et les espaces que
répète un ODT, 64 Mio par défaut ; `Limits::$entries` borne les entrées d'une archive, 10 000 par défaut, et
`Limits::$cells` les cellules des tableaux d'un DOCX ou d'un ODT, 1 000 000 par défaut ; les noms des entrées d'une
archive comptent dans `Limits::$totalBytes`.

### Ajouté

- `Limits::$textBytes` : le texte que peuvent montrer les pages d'un PDF, 64 Mio par défaut — les octets de chaque
  chaîne montrée, chaque fois qu'un formulaire la montre, et les octets du texte que donnent leurs codes ; aussi les
  espaces que répète un ODT.
- `Limits::$entries` : le nombre d'entrées que peut lister une archive DOCX ou ODT, 10 000 par défaut.
- `Limits::$cells` : le nombre de cellules que peuvent contenir les tableaux d'un DOCX ou d'un ODT une fois leurs
  fusions et répétitions disposées, tableaux imbriqués compris, 1 000 000 par défaut.

### Sécurité

- Le texte d'un PDF est compté avant d'être gardé, contre `Limits::$textBytes`, et les codes d'une chaîne sont lus un à
  la fois. Une CMap `ToUnicode` qui donne un long texte pour chaque code, ou un formulaire qui montre les mêmes chaînes
  encore et encore, faisait croître le texte bien au-delà de la taille du fichier, et une longue chaîne allouait une
  liste de chaque code, de son texte et de sa largeur avant que rien n'en soit compté : un PDF de quelques kilo-octets
  pouvait épuiser la mémoire du processus.
- `DocumentImporter::importFile()` ne lit pas plus d'un octet au-delà de la plus grande de `entryBytes` et
  `totalBytes`, et refuse un fichier plus grand sans en lire le reste. Le fichier entier était lu en mémoire avant que
  sa taille soit vérifiée.
- Un objet compressé d'un PDF est trouvé par sa position dans son flux d'objets sans repasser par le flux, et les objets
  d'un flux sont refusés quand ils sont lus dans plus d'octets qu'il n'en contient. Chaque objet était trouvé en copiant
  la liste de son flux, ce qui faisait croître le travail avec le carré du nombre d'objets, et un en-tête qui pointait
  tous ses objets vers un même grand objet le faisait analyser de nouveau pour chacun.
- Les prédicteurs PNG et TIFF, l'ASCII base 85 et l'arbre des pages d'un PDF sont lus par positions, et la taille que
  donne un prédicteur est comptée avant que ses rangées soient reconstituées ; l'ASCII base 85 s'arrête à la limite
  d'une entrée. Une rangée, ou un caractère, devenait une chaîne à part avant qu'aucune limite ne soit vérifiée : un
  flux de quelques mégaoctets prenait des gigaoctets de mémoire, et un arbre des pages profond copiait ses pages à
  chaque niveau.
- Les espaces que répète un `text:s` d'un ODT sont comptés contre `Limits::$textBytes` avant d'être créés. Son nombre
  était pris tel quel : quelques octets demandaient autant d'espaces qu'en contient un entier et épuisaient la mémoire
  du processus.
- Un tableau imbriqué dans une cellule d'un ODT est lu par ses propres cellules, et les tableaux imbriqués plus
  profondément que `Limits::$depth` sont refusés. Chaque tableau imbriqué parcourait toutes les cellules sous lui,
  celles des tableaux qu'il contenait comprises : le texte des cellules les plus profondes doublait à chaque niveau.
- Les fusions des cellules d'un DOCX sont comptées contre `Limits::$cells` avant que la grille soit disposée, et une
  ligne n'est plus recopiée pour chacune de ses cellules. Un `gridSpan` aussi grand qu'un entier, ou une ligne large
  au-dessus de nombreuses lignes étroites, remplissait la mémoire du processus de cellules vides.
- Les lignes et colonnes répétées des tableaux d'un ODT sont comptées contre `Limits::$cells` avant d'être disposées,
  les lignes plus courtes complétées jusqu'à la plus large. Chaque ligne et cellule se répétait 256 fois au plus, mais
  un tableau de nombreuses lignes semblables demandait des millions de cellules.
- Une archive est refusée quand elle liste plus d'entrées que `Limits::$entries`, les noms de ses entrées comptent dans
  `Limits::$totalBytes`, et seules les entrées que demande le format sont lues. Chaque entrée était lue, et son nom
  gardé, quel que soit le nombre qu'en listait l'archive.
- Exige `phil/markup` 0.5.0-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus acceptées.
- Exige `phil/svg-sanitizer` 0.2.0-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/ujo` 0.3.0-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.1.3-alpha - 2026-12-16

### Modifié

- Exige `phil/markup` 0.4 et `phil/ujo` 0.2, les versions mineures publiées le 2026-12-15, et aucune plus ancienne.

### Sécurité

- Exige `phil/markup` 0.4.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.1.2-alpha - 2026-12-08

### Sécurité

- Exige `phil/markup` 0.3.2-alpha, qui borne la taille des tableaux qu'il rend ; les versions antérieures ne sont plus
  acceptées.

## 0.1.1-alpha - 2026-11-24

### Modifié

- Exige la dernière version mineure de chaque dépendance (`phil/markup` 0.3).

## 0.1.0-alpha - 2026-11-20

### Ajouté

- `Format` : DOCX et ses modèles, ODT et ses modèles, ODT plat, RTF, PDF, Markdown et HTML, reconnus d'après un nom de
  fichier ou détectés d'après les octets — un texte OpenDocument par son entrée `mimetype`, une autre archive ZIP comme
  Office Open XML, `%PDF-`, `{\rtf`, un `office:document` XML d'un texte, un texte qui commence par `<` comme HTML ; les
  documents Word 97–2003 et les fichiers Office protégés par mot de passe, nommés `.doc` ou `.dot` ou reconnus par la
  signature d'un fichier composé, refusés.
- `DocumentImporter` : un fichier ou son contenu importé dans un document UJO vérifié par `phil/ujo`, avec ses
  métadonnées, ses images et son rapport ; les lecteurs Markdown et HTML, le normaliseur, le stockage des médias, les
  limites, le nettoyeur SVG et la table des styles donnés ou laissés à leurs valeurs par défaut.
- `Limits` : la plus grande entrée, le plus grand fichier et le plus grand flux décodé, la plus grande archive ou le plus
  grand fichier — Markdown et HTML compris — et tous ses flux, l'imbrication la plus profonde, le plus grand nombre
  d'objets PDF et le plus grand nombre d'opérations de lecture des pages d'un PDF — les formulaires comptés chaque fois
  qu'ils sont dessinés, les liens une fois par segment qu'ils couvrent — ; les tailles déclarées vérifiées avant la
  lecture ; le XML sans accès réseau ni type de document, une entrée vide et un type de document refusés avant
  l'analyse ; une entrée corrompue refusée.
- Le DOCX lu par la bibliothèque elle-même : la partie principale par les relations du paquet ; les paragraphes, les
  titres de section et les titres par nom de style ou niveau hiérarchique, les citations, les blocs de code,
  l'alignement ; gras, italique, souligné, barré, surlignage, exposants et code en ligne, d'après les propriétés de
  segment et les styles de caractère ; les hyperliens et les champs `HYPERLINK`, le plus intérieur l'emportant ; les
  instructions de champ masquées, les champs `TOC` et les contrôles de table des matières de Word comme blocs `toc` ;
  les sauts de ligne et de page ; les listes d'après la numérotation, imbriquées, ordonnées ou non, avec leur compteur
  et leur premier numéro ; les tableaux avec leur rangée d'en-tête, les cellules fusionnées et prolongées ; les notes de
  bas de page et de fin numérotées dans leurs propres suites ; les images DrawingML et VML, intégrées ou liées ; les
  insertions suivies gardées ; les propriétés principales comme métadonnées ; l'Office Open XML strict lu par ses
  espaces de noms transitionnels ; le début d'une liste d'après son instance de numérotation ; le titre du contrôle de
  table des matières de Word.
- L'ODT lu par la bibliothèque elle-même : les paragraphes, les titres de section, les titres, les citations, le code,
  l'alignement et les sauts de page par style ; la mise en forme des caractères par style de texte et ses parents ; les
  liens ; les listes et leurs styles, imbriquées, les paragraphes d'un élément réunis ; les tableaux avec leurs rangées
  d'en-tête, les rangées et cellules répétées, les cellules couvertes ; les notes de bas de page et de fin ; les
  sections et les tables des matières ; les images de l'archive, intégrées en Base64 ou liées ; les métadonnées ; l'ODT
  plat (`.fodt`) par le même lecteur, ses scripts signalés.
- Le RTF lu par la bibliothèque elle-même : les groupes et leur mise en forme des caractères ; les paragraphes, les
  titres, les citations et le code d'après les noms de la feuille de styles et le niveau hiérarchique, l'alignement ;
  les listes par `\ls` et `\ilvl`, ordonnées selon leur marqueur ; les tableaux avec leur rangée d'en-tête ; les notes de
  bas de page et de fin ; les champs `HYPERLINK` et `TOC` ; les images PNG et JPEG avec leur description ; l'Unicode
  avec ses caractères de repli et les pages de code Windows, DOS et Mac ; les informations du document comme
  métadonnées ; les en-têtes et pieds de page, les commentaires, les objets, les formes, le texte masqué et les
  couleurs signalés.
- Le PDF lu par la bibliothèque elle-même, sans programme externe : les tables et flux de références croisées, les flux
  d'objets, un fichier endommagé parcouru ; Flate avec ses prédicteurs, LZW, hexadécimal ASCII et base 85, codage par
  plages ; l'état du texte et les matrices du contenu, les XObjects de formulaire ; les CMaps `ToUnicode`, les encodages
  et leurs différences, les largeurs ; les lignes réunies en titres selon la taille, les paragraphes d'une page à
  l'autre, les listes imbriquées, les mots coupés par un trait d'union réunis, gras, italique, exposants et liens ; les
  en-têtes courants et les artefacts omis ; les images JPEG et 8 bits extraites ; les annotations et les formulaires
  signalés ; les fichiers chiffrés refusés ; les informations du document comme métadonnées.
- La description d'une image DOCX ou ODT, sinon son titre, est l'`alt` de son bloc `image`, tel qu'écrit et coupé à
  1000 caractères ; la légende reste vide. Une image dans une cellule de tableau, un élément de liste ou une note
  devient un bloc image après le tableau, la liste ou le paragraphe de la note.
- `StyleMap` et `StyleRole` : les styles de paragraphe de l'application, par nom ou identifiant, associés à un
  paragraphe, un titre, une citation, du code ou rien, avant les règles intégrées, en DOCX, ODT, ODT plat et RTF.
- Markdown et HTML par les lecteurs de `phil/markup` ; les images d'un collage HTML écrites dans des adresses `data:`
  extraites comme médias.
- `Media`, `MediaStore` et `MediaFolder` : les images extraites, leur type de média lu dans leurs octets, et l'adresse
  qu'affiche chaque bloc image, sous un préfixe par défaut ; un nom de fichier qui se termine toujours par une
  extension du type que montrent les octets ; chaque image SVG nettoyée par `phil/svg-sanitizer` avant
  d'être stockée, où que le document la contienne — corps, tableau, note —, une image refusée en entier omise ; deux
  images différentes d'un même nom distinguées par un numéro.
- `Report`, `Omission` et `Omitted` : ce qui a été omis — commentaires, suppressions suivies, en-têtes et pieds de page,
  zones de texte, formes et graphiques, équations, objets intégrés, images qui ne peuvent pas être affichées, tableaux
  imbriqués, cellules fusionnées, liens internes, texte masqué, couleurs, polices et tailles, macros, éléments HTML, les
  parties des images SVG que le nettoyeur a retirées, les styles omis par la table, les annotations et formulaires
  PDF — par sorte et par détail, comptés et décrits ; sous forme de phrases, et comme bloc `warning` rendu avec le
  document par `Imported::documentWithReport()`.
- `DocumentExporter`, `Exported`, `Contract\MediaSource` et `MediaMap` : un document UJO écrit en DOCX ou en ODT —
  paragraphes, titres, listes, citations, code, tableaux, images, notes de bas de page, liens, sauts de page, tables des
  matières, avertissements et liens — dans les styles que connaît un traitement de texte, relu comme les mêmes blocs ;
  les images de l'application, le SVG nettoyé pour l'ODT ; les blocs et les images sans place signalés ; le même
  document donnant les mêmes octets.
- Les archives ouvertes et écrites en mémoire avec `ZipArchive::openString()` et `ZipArchive::closeString()` sur un PHP
  qui les a, sinon par un fichier temporaire retiré sur-le-champ, les mêmes octets dans les deux cas.
- `DocumentImportException`, `InvalidDocument`, `UnsupportedFormat`, `LimitExceeded` et `ExportFailed`.

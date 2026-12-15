<!-- phil-dev source-sha256=6628400ca6f2701f45882ebbc04e2f56822144ff27392032051c5b353640fa3c -->
# Polices et médias

## Les polices de `phil/fonts-bundle`

```php
$book = $epubFonts->embed($book, 'Example Serif', 'Example Sans');
```

`embed(Book $book, string ...$families)` ajoute, pour chaque face de chaque famille du répertoire de polices (sans tenir
compte de la casse), un fichier et une règle `@font-face` :

- Le fichier est le plus petit des formats de la face, dans l'ordre WOFF2, WOFF, OpenType puis TrueType. Les systèmes de
  lecture lisent WOFF2 même là où PHP ne le peut pas : un fichier `.woff2` est donc incorporé à côté d'un fichier `.ttf`
  voisin lu sans `ext-brotli`. Il est placé sous `fonts.directory`, avec un chemin composé uniquement de lettres, de
  chiffres, de `.`, `_`, `-` et `/`, et il est obscurci lorsque `fonts.obfuscate` est activé.
- Les métadonnées de la face viennent du premier de ses fichiers qui a été lu ; une famille dont aucun fichier n'a pu
  être lu lance `FontNotEmbeddable`.
- Une face dont la licence interdit l'incorporation (`OS/2` restreint), ou n'autorise que les bitmaps, lance
  `FontNotEmbeddable` avant l'écriture du livre. L'obscurcissement ne rend pas incorporable une police restreinte.
- Les règles vont dans une seule feuille de style, à `fonts.stylesheet`, que la bibliothèque lie à chaque document de
  contenu. Leurs URL sont relatives à cette feuille et elles n'ont aucune source `local()`, pour que le système de
  lecture utilise le fichier incorporé.

Les collections sont exclues. Appelez `embed()` une seule fois par livre : un second appel ajoute une seconde feuille de
style au même chemin, ce que la bibliothèque refuse.

## Les médias de `phil/media-bundle`

| Méthode | Retourne |
|---|---|
| `image(Media $media, ?string $path)` | Une ressource image du fichier du média, à `images/<id>-<name>.<extension>` par défaut |
| `cover(Media $media, ?string $path)` | Une `Cover` de cette image avec le texte de remplacement du média ; un média qui n'en a pas lance l'`InvalidBook` de la bibliothèque |
| `font(Media $media, bool $obfuscate, ?string $path)` | Une ressource police, à `fonts/<id>-<name>.<extension>` par défaut |

La bibliothèque vérifie le type de média de chaque fichier par rapport aux types de médias de base d'EPUB. Le chemin par
défaut prend l'extension du type trouvé dans les octets du fichier, jamais une extension du nom sous lequel il a été
envoyé : `photo.php.jpg` qui contient une image PNG devient `images/<id>-photo.png`. Le nom est le nom sûr du média
jusqu'à son premier point, un slug ASCII, `Été (1).svg` donnant `Ete-1`. Un chemin donné est vérifié par `phil/epub`,
qui refuse un chemin absolu ou qui sort du dossier du paquet par `..` (zip slip) : aucune entrée du livre n'est écrite
hors de lui, quel que soit le programme qui le décompresse.

<!-- phil-dev source-sha256=6ec2cff56fdf0d4ae3afcaae688fee5dd7a03c57c26447a24df6c6a1524928d2 -->
# Markdown

Un fichier Markdown commence par les champs de l'élément en YAML, sans le corps, après une clé `archive` qui dit de quel
élément il s'agit. Le texte suit :

```markdown
---
archive:
  kind: page
  id: '42'
  url: 'https://site-a.example/rules'
title: 'The rules'
publishedAt: '2026-12-23T09:30:00-05:00'
---

Read the [edition \[revised\]](../../content/page/edition-3f0c1f5b8a7d2e64c1b09a7f5e3d2846.md) first.
```

Chaque caractère que Markdown prendrait pour de la syntaxe est échappé, pour que le texte se relise comme il a été écrit,
y compris les crochets du titre d'un lien. Un lien vers un élément de l'archive mène à son fichier ; tout autre garde son
adresse.

## Ce qui est simplifié

Markdown n'a pas de forme pour une partie de ce que contient un document UJO : des colonnes, une galerie, une cellule
fusionnée, un mot souligné. Le fichier Markdown contient alors le texte, un lien ou une image, et un constat `simplified`
nomme ce qu'il laisse de côté. Le document UJO de l'archive ne perd rien.

Il en va de même de ce que `phil/markup` ne relirait pas : une liste ou un bloc imbriqué sur plus de cinq niveaux, les
tabulations qui indentent les lignes d'un bloc de code, une note sans titre qui commence par un intertitre, un code qui
contient un crochet dans un lien. Une lettre qui touche la marque d'une emphase peut s'écrire en entité,
`**Note.**&#84;ext`, sinon la marque serait lue comme un astérisque.

`MarkdownWriter` s'utilise aussi seul :

```php
use Phil\ContentArchive\Markdown\MarkdownWriter;
use Phil\Ujo\Ujo;

$markdown = new MarkdownWriter()->write(new Ujo()->decode($json));
$markdown->text;
$markdown->simplified; // ['gallery', 'inline.u']
```

## Lire un fichier retouché

```php
use Phil\ContentArchive\ArchiveReader;
use Phil\ContentArchive\BodySource;

$archive = new ArchiveReader($models)->read($bytes, BodySource::EditedMarkdown);
```

Un fichier Markdown qui ne correspond plus à son SHA-256 a été retouché, et son élément en est lu, avec un constat
`read-from-markdown`. Tout autre fichier doit encore correspondre.

- Les champs et le texte sont comparés séparément : quand seul l'en-tête a été retouché, le document UJO reste tel quel.
- Quand le texte a été retouché, `phil/markup` le lit, et ce que le fichier avait simplifié est perdu : le constat
  `simplified` le nomme, pour qu'une personne [décide avant l'import](import.md#mise-en-forme-perdue).
- Seules les deux premières lignes de `---` bornent l'en-tête. Une autre, plus bas, est un séparateur du texte.
- Un champ retiré de l'en-tête est retiré de l'élément. Une date peut s'écrire sans guillemets ; le modèle du type la
  juge.
- Un lien vers le fichier d'un élément devient un lien vers l'adresse de cet élément, trouvé par son identifiant dans le
  manifeste, et l'élément s'ajoute aux références. Un lien vers un fichier que l'archive ne contient pas, ou vers un
  élément sans adresse, donne un constat `unresolved-link` et reste tel quel.
- Le HTML brut est du texte, à moins de donner à la lecture un `MarkdownReader` construit avec `rawHtml: true` et un
  normaliseur qui l'accepte.
- Les alias YAML sont refusés, et un en-tête contient au plus 256 Kio et 20 000 valeurs.

On ne peut pas ajouter un contenu ou un fichier média en l'ajoutant au dossier : le manifeste nomme chaque fichier.

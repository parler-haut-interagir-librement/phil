<!-- phil-dev source-sha256=f691b0e629d4d9cd328329c99e29b9ec3e04738ee4f8f538b8c455806e4f6753 -->
# Mise à niveau

[English](UPGRADE.md)

Ce qu'une application fait quand elle passe d'une version de `phil/svg-blocks` à la suivante. Le
[journal des modifications](CHANGELOG.fr.md) liste chaque changement.

## De la 0.1.4 à la 0.1.5

Les clés des dessins commencent par `v3.`, et un dessin conservé avec une clé `v2.` n'est plus digne de confiance : une
telle clé pouvait valoir pour un balisage écrit par l'auteur d'un document. Rien n'est perdu, et aucune donnée n'est à
migrer : un bloc dont le dessin n'est pas digne de confiance est affiché avec son rendu propre, par exemple la formule
ou le code sous forme de texte.

Un dessin est refait :

- quand son document est enregistré, par `BlockMarkup::render()` ;
- ou tout de suite, par une passe sur les documents enregistrés : `render($document, withDeferred: true)` sur chacun,
  enregistré quand `Rendered::$changed` vaut `true`.

Un bloc dont la source contient un caractère NUL n'est plus dessiné : retirez ce caractère de son texte.

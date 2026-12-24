<!-- phil-dev source-sha256=ca6874b86121896aa8b22905a4b24e409b90e63835b5d90d3d690b87a0d458c1 -->
# Signature

Un document est du JSON qu'envoie un client ; le dessin qu'il conserve est du balisage écrit dans les pages des
lecteurs sans être assaini de nouveau. Rien de ce qu'envoie un client ne doit devenir ce balisage : `Signer` fait la
différence.

```php
new Signer(#[SensitiveParameter] string $secret)    // at least 32 bytes
```

`sign($type, $source, $markup)` retourne `v3.` suivi du HMAC-SHA256 du type, de la source et du balisage, chacun précédé
de sa longueur en nombre de 64 bits gros-boutiste, en Base64 compatible URL sans remplissage : quels que soient les
octets d'une partie, aucune autre suite de parties ne donne le même message. De plus, `BlockMarkup` refuse de dessiner
une source qui contient un caractère NUL. Le HMAC est fait sous une clé que HKDF-SHA256 dérive du
secret avec l'étiquette `Signer::KEY_USAGE`, `phil_svg_blocks.drawing_key` : un condensé fait pour un autre usage du
même secret ne passe jamais pour la clé d'un dessin. `trusts(Block $block, $markup, $key)` compare, en temps constant,
la clé avec celle du type et de la source actuelle du bloc : une clé forgée, un balisage modifié dans la base de
données ou une source modifiée depuis le dessin échouent tous. Le préfixe nomme la construction ; une clé d'une autre
construction n'est pas digne de confiance, et son bloc est affiché avec son rendu propre jusqu'à ce qu'il soit dessiné
de nouveau.

## Rendu

`HtmlRenderer::withStoredMarkup()` de `phil/ujo` prend la vérification sous forme de fermeture :

```php
$renderer = HtmlRenderer::default()->withStoredMarkup($signer->trusts(...));
```

Un bloc dont le dessin est digne de confiance est écrit sous forme de `<div>` autour de son MathML, ou de `<figure>`
autour de son SVG avec sa légende ; tout autre bloc revient à son rendu propre. Les moteurs EPUB et d'impression qui
produisent leur rendu par le même `HtmlRenderer` obtiennent aussi le dessin.

## Le secret

Le secret est celui de l'application — dans Symfony, le secret du noyau par défaut. Le changer rend chaque dessin
indigne de confiance : les lecteurs voient le rendu propre des blocs jusqu'à ce que chaque document soit enregistré de
nouveau, ou qu'une passe sur les documents les redessine.

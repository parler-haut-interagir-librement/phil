<!-- phil-dev source-sha256=b756fd5d6440dfcdb3b1b6842f094a70ed321ad6fffcf839e46f8787b84d8c8b -->
# Traduire depuis le site

Importez `config/page_mode.php`, puis employez *Montrer les liens sur le site* dans la page des traductions. Dès lors,
pour cette personne et cette session seulement, un lien suit chaque texte du site qu'elle peut traduire. Il ouvre la
page de ce texte, qui ramène là où elle était.

Les messages des domaines nommés dans `phil_translation_ui.domains` sont marqués sans changer vos gabarits. Pour vos
contenus, appelez `PageTranslations` là où vous appeliez `Translations::translated()` :

```php
use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationUi\Application\PageTranslations;
use Phil\Ujo\Document;

function articleInFrench(PageTranslations $translations, Document $source): Document
{
    return $translations->translated('article:42', $source, LanguageTag::of('fr'));
}
```

Un visiteur reçoit le même document qu'avant. La référence est celle que donne votre `DocumentProvider` : les textes
d'un contenu qu'aucun fournisseur ne connaît, ou lu dans sa propre langue, n'ont pas de lien.

## Comment ça marche

Chaque texte est écrit entre des caractères invisibles, remplacés par des liens dans la page terminée. Un texte qui ne
peut pas porter de lien — le texte de remplacement d'une image, le titre de la page, une option de liste — est donné à
la fin de la page. Près d'un lien ou d'un bouton, le nouveau lien vient après lui. Un texte écrit par un script n'a pas
de lien.

Chargez aussi la feuille de style du paquet dans les pages du site, sinon les liens s'affichent comme des liens
ordinaires.

## Limites à connaître

- Le mode agit sur les pages lues dans un navigateur : jamais sur un formulaire envoyé, la requête d'un script, les
  pages de ce paquet ou une route déclarée `stateless`.
- Pour savoir si le mode est allumé, une page avec des textes à traduire ouvre la session d'un visiteur qui en a déjà
  une. Symfony lui répond alors `private` : un cache partagé ne garde pas cette réponse.
- La page marquée n'est jamais mise en cache : elle répond `no-store`. **Un morceau de page que votre application met
  elle-même en cache** — avec la balise `cache` de Twig, par exemple — pourrait garder les caractères invisibles. Ils
  sont retirés des pages des autres visiteurs, mais pour la personne qui traduit, les liens de ce morceau
  manqueraient ou mèneraient à un autre texte. Passez outre votre propre cache quand `PageMode::isOn()`.
- Un PDF, un classeur ou un courriel fabriqué pendant l'affichage d'une telle page garde les caractères invisibles.
  Fabriquez-les ailleurs, ou cachez d'abord les liens.
- Au plus 5 000 textes sont marqués dans une page.

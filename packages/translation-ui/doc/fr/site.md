<!-- phil-dev source-sha256=65fc77b89997348284930b882837b97b0f39a3b15a6bba24c567fbaab993c6e5 -->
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
- La page marquée n'est jamais mise en cache : elle répond `no-store`. Les fragments de la balise `cache` de Twig sont
  dessinés de nouveau pour la personne qui traduit, sans être lus dans le cache ni y être écrits ; une page faite de
  tels fragments ouvre, elle aussi, la session d'un visiteur qui en a une.
- **Un autre cache de votre application**, appelé d'un contrôleur par exemple, doit faire de même. Donnez-lui
  `PageModeCache`, comme ci-dessous, ou passez outre quand `PageMode::isOn()`. Sinon, les liens de ce qu'il garde
  manqueraient ou mèneraient à un autre texte ; les autres visiteurs ne les voient jamais.
- Un PDF, un classeur ou un courriel fabriqué pendant l'affichage d'une telle page garde les caractères invisibles.
  Fabriquez-les ailleurs, ou cachez d'abord les liens. Un flux d'événements (`text/event-stream`) les garde aussi : il
  est envoyé tel quel, pour qu'aucun événement n'attende.
- Au plus 5 000 textes sont marqués dans une page.
- Un message qui est lui-même une adresse, comme `https://example.org/fr`, n'est pas marqué et n'a pas de lien : ce qui
  l'affiche doit pouvoir la contrôler. Traduisez-le depuis la liste des messages.
- Une adresse dans laquelle quelqu'un a écrit un de ces caractères invisibles ne se recolle pas quand ils sont retirés :
  U+FFFD prend leur place, et l'adresse ne mène nulle part. Plus de seize à la suite laissent U+FFFD dans tout texte.

## Votre propre cache

```yaml
# config/services.yaml
services:
    app.page_cache:
        class: Phil\TranslationUi\Infrastructure\Cache\PageModeCache
        arguments:
            - '@cache.app.taggable'
            - '@Phil\TranslationUi\Application\Contract\PageMode'
```

Ce qu'un contrôleur y prend est calculé pour la personne qui traduit et a allumé le mode, et gardé pour tous les autres.

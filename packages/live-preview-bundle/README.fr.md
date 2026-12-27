<!-- phil-dev source-sha256=43da4b2b872d4760f5ee44099cb4f72486d07af967b8d28709be37c6730f3afd -->
# phil/live-preview-bundle

**Aperçu en direct : plusieurs cibles, tailles d'appareil, HTML remplacé sur place par le morphing de Turbo.**

phil/live-preview-bundle montre un contenu à côté de son formulaire pendant qu'on le modifie. Le serveur rend la page
avec la saisie du formulaire, par vos propres gabarits, et rien n'est enregistré.

- **Plusieurs cibles, plusieurs modes** : un article, un événement, une infolettre, chacun comme sa page, sa carte de
  partage ou son courriel.
- **Tailles d'appareil** : téléphone, tablette, ordinateur ou les vôtres, et une fenêtre à part pour un second écran.
- **Remplacé sur place** par le morphing de Turbo : le défilement reste où il était.
- **Retour au champ** : un clic sur un élément de l'aperçu met le focus dans le champ qu'il montre. Les attributs qui
  le permettent ne sont jamais sur la page publiée.
- **Vérifications dans le panneau** : ce que `phil/accessibility-check` trouve, et la longueur du titre.
- **Sûr** : seul qui peut modifier un contenu en voit l'aperçu, aucun script de la page ne s'exécute, et rien n'est mis
  en cache.

**Pas encore testé.** Le code est écrit ; ses tests ne le sont pas, et aucune version n'est sortie.

## État

| Partie | État |
|---|---|
| `PhilLivePreviewBundle` et sa configuration `phil_live_preview` | Écrit, testé en partie |
| Cibles, modes, accès, vérifications et fonctions Twig | Écrit, pas encore testé |
| Le panneau : contrôleur, gabarit et feuille de style | Écrit, pas encore testé dans un navigateur |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis et l'installation. |
| [Utilisation](doc/fr/usage.md) | Décrire une cible, montrer le panneau, revenir à un champ. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer, les étiquettes à compléter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du bundle, et les serveurs que lisent ses tests d'intégration. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```php
// config/bundles.php
Phil\LivePreviewBundle\PhilLivePreviewBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_live_preview.yaml
phil_live_preview: ~
```

Importez les [routes](doc/fr/installation.md#les-routes), écrivez un
[`PreviewTarget`](doc/fr/usage.md#décrire-ce-qui-est-montré), puis placez le panneau à côté du formulaire :

```twig
<div class="phil-live-preview-layout">
    <div>
        {{ form_start(form, {attr: {id: 'article-form'}}) }}
        {{ form_widget(form) }}
        {{ form_end(form) }}
    </div>
    {{ live_preview_panel('article', article.id, 'article-form') }}
</div>
```

## Prérequis

PHP 8.5 ou une version plus récente, et Symfony 8.2 ou une version plus récente.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).

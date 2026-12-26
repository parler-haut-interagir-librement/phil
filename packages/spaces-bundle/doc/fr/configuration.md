<!-- phil-dev source-sha256=323d71b6828de614aec5cc40831f82895835fac74ee6864d3edb0b9756d5553b -->
# Configuration

Chaque option, avec sa valeur par défaut :

```yaml
# config/packages/phil_spaces.yaml
phil_spaces:
    store: doctrine
    entity_manager: default
    modules: []
    pages:
        enabled: true
        layout: '@PhilSpaces/layout.html.twig'
        translation_domain: messages
```

| Option | Défaut | Ce qu'elle fait |
|---|---|---|
| `store` | `doctrine` | Où sont gardés les choix des espaces : `doctrine`, ou `memory` pour les tests. |
| `entity_manager` | `default` | Le gestionnaire d'entités Doctrine de la table. |
| `modules` | `[]` | Des modules déclarés ici, avant ceux déclarés en services. |
| `pages.enabled` | `true` | Inscrit les pages, quand TwigBundle, SecurityBundle et, pour la mise en page par défaut, PhilUxKitBundle sont là. |
| `pages.layout` | `@PhilSpaces/layout.html.twig` | Le gabarit Twig que les pages prolongent, celui de phil/ux-kit-bundle par défaut ; il définit les blocs `title` et `content`. |
| `pages.translation_domain` | `messages` | Le domaine des libellés de vos modules, réglages, permissions et rôles. |

## Un module

```yaml
phil_spaces:
    modules:
        - name: forum
          label: Forum
          kinds: [group, course]
          requires: []
          permissions:
              forum.read: [member, organizer]
              forum.post: [member, organizer]
          settings:
              posts_per_page: { type: integer, default: 20, min: 5, max: 100 }
              open: { type: boolean, default: true }
              welcome: { type: text, default: '', max_length: 2000 }
              sort: { type: choice, default: newest, choices: [newest, oldest] }
          tab: { route: app_group_forum, label: Forum, after: [meetings] }
```

Seuls `name` et `label` sont obligatoires. Une définition fautive arrête la construction du conteneur. Ce qui touche
l'ensemble des modules — une dépendance absente, un cycle, un nom déclaré deux fois — est refusé au premier usage du
registre.

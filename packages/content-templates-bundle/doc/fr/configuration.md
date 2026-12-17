<!-- phil-dev source-sha256=0513ab73a8310569ace99996fb9efe4f77e05dd85437ea14e24525e56c28866e -->
# Configuration

La configuration du bundle se trouve sous `phil_content_templates` :

```yaml
# config/packages/phil_content_templates.yaml
phil_content_templates:
    enabled: true
    store: doctrine
    connection: default
    chooser:
        enabled: true
        layout: 'base.html.twig'
        use_route: app_page_new
        timezone: America/Toronto
    replies:
        timezone: America/Toronto
```

| Option | Valeur par défaut | Effet |
|---|---|---|
| `enabled` | `true` | Enregistre les services du bundle ; `false` n'en enregistre aucun. |
| `store` | `doctrine` | Où gabarits et gabarits par défaut sont gardés : `doctrine`, dans deux tables de Doctrine DBAL, ou `memory`, pour les tests. |
| `connection` | `default` | La connexion Doctrine DBAL des tables, au schéma de laquelle le bundle les ajoute. |
| `chooser.enabled` | `false` | Enregistre la page qui choisit un gabarit. |
| `chooser.layout` | `@PhilContentTemplates/layout.html.twig` | Le gabarit Twig que la page étend, qui définit les blocs `title` et `content_templates`. |
| `chooser.use_route` | aucune | La route de l'application qui emploie le gabarit choisi ; elle reçoit `template`, `purpose`, `type` et `id`. Sans elle, aucun lien. |
| `chooser.timezone` | `UTC` | Le fuseau de `{{ today }}` et de `{{ now }}` dans un aperçu. |
| `replies.timezone` | `UTC` | Le fuseau de `{{ today }}` et de `{{ now }}` dans une réponse du soutien ou de la modération. |

Les services sont `Phil\ContentTemplates\TemplateLibrary`, `Phil\ContentTemplates\TemplateRenderer`, sur le service
`clock`, et `Phil\ContentTemplates\Contract\TemplateStoreInterface`, alias de `DbalTemplateStore` ou de
`InMemoryTemplateStore` ; tous trois sont publics. Quand `phil/helpdesk-bundle` est enregistré,
`Phil\ContentTemplatesBundle\Integration\Helpdesk\TemplateCannedReplies` l'est aussi ; quand `phil/moderation-bundle`
l'est, `Phil\ContentTemplatesBundle\Integration\Moderation\TemplateModerationReplies`. Les deux sont publics : voir
[Réponses du soutien et de la modération](replies.md).

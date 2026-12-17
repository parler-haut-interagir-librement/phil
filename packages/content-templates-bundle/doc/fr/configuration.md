<!-- phil-dev source-sha256=482f5ae77531b4a8828e8485b50d7ec2ef3608f3e9ab3a1cdfeffba00f0eb785 -->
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

Les services sont `Phil\ContentTemplates\TemplateLibrary`, `Phil\ContentTemplates\TemplateRenderer`, sur le service
`clock`, et `Phil\ContentTemplates\Contract\TemplateStoreInterface`, alias de `DbalTemplateStore` ou de
`InMemoryTemplateStore` ; tous trois sont publics.

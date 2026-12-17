<!-- phil-dev source-sha256=1c3749cbfc211496d85e1f57ba7c8d409cfda77da69d6b4155032b816dd10199 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Phil\ContentTemplatesBundle\PhilContentTemplatesBundle` | Le bundle : sa configuration `phil_content_templates` et ses services. |
| `Phil\ContentTemplatesBundle\Infrastructure\Doctrine\DbalTemplateStore` | Les gabarits et les gabarits par défaut dans Doctrine DBAL. |
| `Phil\ContentTemplatesBundle\Infrastructure\Doctrine\ContentTemplateTables` | Les deux tables, ajoutées à un schéma. |
| `Phil\ContentTemplatesBundle\Infrastructure\Doctrine\ContentTemplatesSchemaListener` | Ajoute les tables au schéma que l'ORM génère pour leur connexion. |
| `Phil\ContentTemplatesBundle\Infrastructure\Doctrine\TemplateRow` | Un gabarit comme ligne de la table des gabarits, et l'inverse. |
| `Phil\ContentTemplatesBundle\Infrastructure\Http\ChooseController` | La page qui choisit un gabarit ; ses routes et l'attribut `PHIL_CONTENT_TEMPLATES_CHOOSE`. |
| `Phil\ContentTemplatesBundle\Infrastructure\Http\Pages` | Rend les gabarits Twig du bundle avec leur mise en page. |

| Service | Ce que c'est |
|---|---|
| `Phil\ContentTemplates\TemplateLibrary` | La librairie, publique. |
| `Phil\ContentTemplates\TemplateRenderer` | Le moteur de rendu, sur le service `clock`, public. |
| `Phil\ContentTemplates\Contract\TemplateStoreInterface` | Le magasin, public : `DbalTemplateStore` ou `InMemoryTemplateStore`. |

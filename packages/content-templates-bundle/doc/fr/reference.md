<!-- phil-dev source-sha256=ef0da7771f8e58f32a533e19777d60dc141ce96e17bbda10333a0868b21d0622 -->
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
| `Phil\ContentTemplatesBundle\Integration\Helpdesk\TemplateCannedReplies` | Les réponses types de `phil/helpdesk-bundle`, tirées des réponses du soutien d'une file. |
| `Phil\ContentTemplatesBundle\Integration\Moderation\TemplateModerationReplies` | Les explications de `phil/moderation-bundle`, écrites à partir des réponses de modération d'un rôle. |

| Service | Ce que c'est |
|---|---|
| `Phil\ContentTemplates\TemplateLibrary` | La librairie, publique. |
| `Phil\ContentTemplates\TemplateRenderer` | Le moteur de rendu, sur le service `clock`, public. |
| `Phil\ContentTemplates\Contract\TemplateStoreInterface` | Le magasin, public : `DbalTemplateStore` ou `InMemoryTemplateStore`. |
| `Phil\ContentTemplatesBundle\Integration\Helpdesk\TemplateCannedReplies` | Public, quand `phil/helpdesk-bundle` est enregistré. |
| `Phil\ContentTemplatesBundle\Integration\Moderation\TemplateModerationReplies` | Public, sur le `CurrentModerator` de la modération, quand `phil/moderation-bundle` est enregistré. |

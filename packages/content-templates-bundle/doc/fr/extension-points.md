<!-- phil-dev source-sha256=5df2df359bd964189615467a3a1e7d54782e9ae09a7b479091528a6dd9064378 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faire |
|---|---|
| Garder les gabarits ailleurs | Faire de `Phil\ContentTemplates\Contract\TemplateStoreInterface` l'alias de votre service. |
| Décider qui peut choisir un gabarit | Écrire un voteur pour `PHIL_CONTENT_TEMPLATES_CHOOSE` sur une `Phil\ContentTemplates\Scope`. |
| Employer le gabarit choisi | Nommer votre route dans `chooser.use_route` ; elle reçoit `template`, `purpose`, `type` et `id`. |
| Changer l'allure de la page | Nommer votre gabarit Twig dans `chooser.layout`, ou remplacer les gabarits dans `templates/bundles/PhilContentTemplatesBundle/`. |
| Changer ses textes | Remplacer le domaine `phil_content_templates` dans vos traductions. |

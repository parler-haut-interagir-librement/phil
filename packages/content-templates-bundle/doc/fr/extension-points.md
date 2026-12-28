<!-- phil-dev source-sha256=17d69d3b76c9fced4685e71436e3f0223dbb4cc39960e3c8a5adc247176cf7ba -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faire |
|---|---|
| Garder les gabarits ailleurs | Faire de `Phil\ContentTemplates\Contract\TemplateStoreInterface` l'alias de votre service. `save()` oublie aussi les choix par défaut que le gabarit ne peut plus servir. |
| Décider qui peut choisir un gabarit | Écrire un voteur pour `PHIL_CONTENT_TEMPLATES_CHOOSE` sur une `Phil\ContentTemplates\Scope`. |
| Employer le gabarit choisi | Nommer votre route dans `chooser.use_route` ; elle reçoit `template`, `purpose`, `type` et `id`. |
| Changer l'allure de la page | Nommer votre gabarit Twig dans `chooser.layout`, ou remplacer les gabarits dans `templates/bundles/PhilContentTemplatesBundle/`. |
| Proposer les gabarits comme réponses types du service d'aide | Nommer `TemplateCannedReplies` dans `phil_helpdesk.canned_reply_source` ; limiter les réponses à `helpdesk-queue:<file>`. |
| Écrire l'explication d'une décision de modération | Appeler `TemplateModerationReplies::grounds()` depuis votre formulaire de décision ; limiter les réponses à `moderation-role:<rôle>`. |
| Changer ses textes | Remplacer le domaine `phil_content_templates` dans vos traductions. |

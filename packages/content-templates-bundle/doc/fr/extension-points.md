<!-- phil-dev source-sha256=6b8f190a9ece370c0d3e49af09e63a121ccacbf8ce34fbde28506088c36be117 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faire |
|---|---|
| Garder les gabarits ailleurs | Faire de `Phil\ContentTemplates\Contract\TemplateStoreInterface` l'alias de votre service. |
| Décider qui peut choisir un gabarit | Écrire un voteur pour `PHIL_CONTENT_TEMPLATES_CHOOSE` sur une `Phil\ContentTemplates\Scope`. |
| Employer le gabarit choisi | Nommer votre route dans `chooser.use_route` ; elle reçoit `template`, `purpose`, `type` et `id`. |
| Changer l'allure de la page | Nommer votre gabarit Twig dans `chooser.layout`, ou remplacer les gabarits dans `templates/bundles/PhilContentTemplatesBundle/`. |
| Proposer les gabarits comme réponses types du service d'aide | Nommer `TemplateCannedReplies` dans `phil_helpdesk.canned_reply_source` ; limiter les réponses à `helpdesk-queue:<file>`. |
| Écrire l'explication d'une décision de modération | Appeler `TemplateModerationReplies::grounds()` depuis votre formulaire de décision ; limiter les réponses à `moderation-role:<rôle>`. |
| Changer ses textes | Remplacer le domaine `phil_content_templates` dans vos traductions. |

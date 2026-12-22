<!-- phil-dev source-sha256=3ab37b23574de24d7cd4888ce5e3eb1ef8fc23942b942b6b32d3e6df930d5627 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faire |
|---|---|
| Garder les renseignements ailleurs | Faire de `Phil\AccessibilityInfoBundle\Domain\Contract\InfoStore` un alias de votre propre service |
| Garder les besoins scellés ailleurs | Faire de `Phil\AccessibilityInfoBundle\Domain\Contract\AccessNeedsStore` un alias de votre propre service |
| Sceller les besoins autrement | Nommer votre `AccessNeedsSealer` dans `access_needs.sealer` ; il lie le contexte comme donnée associée |
| Décider qui organise un événement | Écrire un voteur sur `organizer.attribute` ; son sujet est la clé |
| Habiller les pages | Donner votre propre gabarit à `layout`, ou remplacer `@PhilAccessibilityInfo/page.html.twig` et `organizer.html.twig` dans `templates/bundles/PhilAccessibilityInfoBundle/` |
| Formuler les pages | Remplacer les messages du domaine `phil_accessibility_info` |

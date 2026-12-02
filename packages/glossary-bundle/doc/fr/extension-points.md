<!-- phil-dev source-sha256=5fb9dfc7814c11dd155f78e8b89e58a9d99263029bfbc0469e8857f192e10f6d -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faire |
|---|---|
| Lire les termes ailleurs que dans la table du bundle | Implémenter `Phil\GlossaryBundle\Application\Contract\TermSourceInterface` et nommer le service dans `source`. Appeler `Glossary::forget()` quand un de vos termes change. |
| Garder les termes ailleurs, toujours écrits par `Terms` | Faire de `Phil\GlossaryBundle\Domain\Contract\TermRepositoryInterface` un alias de votre service. |
| Donner à chaque terme une adresse à vous | Implémenter `Phil\GlossaryBundle\Application\Contract\TermUrlsInterface` et nommer le service dans `term_urls`. Rendre null pour un terme sans page. |
| Ignorer d'autres éléments | Les lister dans `linking.skip` ou `spelling.skip`, ou marquer un élément `data-glossary="off"`. |
| Changer la page du glossaire | Surcharger `@PhilGlossary/glossary.html.twig`, ou écrire votre gabarit avec `glossary_entries()` et `glossary_url()`. |
| Styler ou enrichir les marques | Sélectionner `.glossary-term` et lire `data-glossary-term`, le slug, pour l'infobulle d'un contrôleur Stimulus à vous. |
| Vérifier un glossaire au déploiement | Lancer `phil:glossary:audit <locale> --glossary=<clé>`, qui échoue sur un conflit. |

Les marques qu'écrit le lieur, leur classe et leurs attributs, et l'ordre dans lequel les graphies sont essayées font
partie du comportement que rapporte le CHANGELOG.

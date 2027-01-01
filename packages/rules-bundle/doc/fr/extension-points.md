<!-- phil-dev source-sha256=03b8523ae1d4d8bdab764d3ca895c908c37b427a0437b614d0be5caff78e30a6 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Ajouter un type de condition à des portées | Implémentez `Phil\Rules\Type\ConditionType` avec `#[AsConditionType(scopes: […])]`, ou étiquetez le service `phil_rules.condition_type` avec un `scope` |
| Ajouter une portée depuis un paquet | Prépendez `phil_rules: { scopes: […] }` dans le `prependExtension()` du paquet |
| Donner les faits d'une portée | Implémentez `Application\Contract\FactProviderInterface` ; l'autoconfiguration l'étiquette `phil_rules.fact_provider` |
| Conserver les règles ailleurs | Mettez `storage: false` et créez un alias de `Domain\Contract\NamedRuleRepositoryInterface` vers votre propre stockage |
| Réagir au changement d'une règle | Écoutez `Domain\Event\RuleDefined` et `Domain\Event\RuleRemoved` |
| Demander une règle dans la sécurité de Symfony | Utilisez l'attribut `rule:<name>`, ou `RuleVoter::attribute($name)` |
| Offrir les types dans un éditeur ou une API | Lisez `RuleScopes::describe($scope)`, ou `phil:rules:types --json` |

## Écrire un stockage

Un stockage implémente `NamedRuleRepositoryInterface`. Il garde une règle ajoutée à la révision qu'elle porte, qui n'est
pas 1 : avec Doctrine, écrivez-la après l'insertion, où une colonne de version prend sa valeur par défaut.

Il refuse avec `StaleRule` une règle ajoutée sous un nom qu'une autre requête a pris en premier, ainsi qu'une sauvegarde
ou un retrait dont la révision conservée n'est plus celle à laquelle la règle a été lue ; il augmente la révision à
chaque sauvegarde. Il renvoie ses pages par ordre de nom, après
le nom donné, dans la limite de `MAX_PAGE` règles.

## Mode worker

Aucun service ne garde quoi que ce soit d'une requête à la suivante, sauf `RuleBook`, dont les règles compilées sont
bornées et oubliées par `kernel.reset`. Un type de condition et un fournisseur de faits ne gardent rien non plus entre
deux appels.

<!-- phil-dev source-sha256=db5bab2fc9fd4e5445fa674f611b76ccb78d7f6da1c63efd51ee2645bc672caf -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Phil\RulesBundle\PhilRulesBundle` | Le bundle : sa configuration `phil_rules`, ses services et le mapping Doctrine. |
| `Attribute\AsConditionType` | Enregistre un type de condition dans les portées qu'il nomme, ou dans toutes les portées. |
| `Application\RuleBook` | Les règles nommées : définies, révisées et retirées à la révision lue, compilées une fois par requête, évaluées par nom. |
| `Application\RuleScopes` | Les portées déclarées et leurs registres de types de conditions, les limites, la forme canonique d'une règle. |
| `Application\ScopeFacts` | Les faits des fournisseurs étiquetés, joints à ceux de l'appelant, un fait donné deux fois est refusé. |
| `Application\Contract\FactProviderInterface` | Les faits que l'application donne aux règles d'une portée sur un sujet et sur une personne. |
| `Application\Exception\UnknownRule` | Aucune règle n'est conservée sous ce nom. |
| `Application\Exception\UnknownScope` | Une portée que la configuration ne déclare pas. |
| `Application\Exception\BrokenRule` | Une règle conservée que sa portée n'accepte plus. |
| `Application\Exception\RuleScopeMismatch` | Un nom défini de nouveau dans une autre portée. |
| `Application\Exception\ConflictingFact` | Deux sources donnent le même fait. |
| `Domain\Model\NamedRule` | Une règle conservée sous son nom, dans sa portée, avec sa définition, son empreinte et sa révision. |
| `Domain\Contract\NamedRuleRepositoryInterface` | Là où les règles nommées sont conservées, chaque changement vérifié par rapport à sa révision. |
| `Domain\Event\RuleDefined` | Une règle conservée pour la première fois ou avec une nouvelle définition ou étiquette. |
| `Domain\Event\RuleRemoved` | Une règle retirée. |
| `Domain\Exception\RulesBundleExceptionInterface` | Chaque exception du bundle. |
| `Domain\Exception\InvalidNamedRule` | Un nom, une portée ou une étiquette qui enfreint sa forme. |
| `Domain\Exception\StaleRule` | Un changement fait sur une révision qui n'est plus celle qui est conservée. |
| `Infrastructure\Doctrine\DoctrineNamedRuleRepository` | Les règles nommées avec Doctrine, changements écrits à la révision lue. |
| `Infrastructure\Security\RuleVoter` | L'attribut `rule:<name>` de la sécurité de Symfony. |
| `Infrastructure\Console\LintRuleCommand` | `phil:rules:lint` : des fichiers de règles vérifiés par rapport à une portée. |
| `Infrastructure\Console\ListRulesCommand` | `phil:rules:list` : les règles conservées, chacune vérifiée par rapport à sa portée. |
| `Infrastructure\Console\DescribeTypesCommand` | `phil:rules:types` : les types de conditions de chaque portée. |
| `Infrastructure\DependencyInjection\RulesServices` | Les services, les étiquettes et les paramètres du bundle. |
| `Infrastructure\DependencyInjection\ConditionTypesPass` | Remplit chaque portée avec les types étiquetés pour elle. |

## Services

| Service | Public | Rôle |
|---|---|---|
| `Phil\RulesBundle\Application\RuleBook` | oui | Les règles nommées ; réinitialisé entre les requêtes |
| `Phil\RulesBundle\Application\RuleScopes` | oui | Les portées et leurs types de conditions |
| `Phil\RulesBundle\Application\ScopeFacts` | oui | Les faits des fournisseurs |
| `Phil\RulesBundle\Domain\Contract\NamedRuleRepositoryInterface` | oui, un alias | Le stockage, `DoctrineNamedRuleRepository` par défaut |
| `phil_rules.limits` | non | Les `Phil\Rules\Limits` de chaque règle |

## Étiquettes

| Étiquette | Ajoutée par | Attributs |
|---|---|---|
| `phil_rules.condition_type` | `#[AsConditionType]`, ou à la main | `scope` : une portée ; répétez l'étiquette pour plusieurs, omettez-la pour toutes les portées |
| `phil_rules.fact_provider` | l'autoconfiguration de `FactProviderInterface` | aucun |

<!-- phil-dev source-sha256=9477a43b0df1d3bd4f2dd25ee9948aa22e82cdf09576e41c29cb9b9f2070fa6d -->
# Règles nommées

## Portées et types de conditions

Une portée regroupe les règles qui sont évaluées par rapport aux mêmes faits — l'accès à un cours, le prix d'un
panier — et fixe les types de conditions qu'elles peuvent nommer. La configuration déclare les portées ; chacune
accepte :

- les comparaisons génériques de phil/rules, sauf si `built_in` vaut `false` ;
- chaque service étiqueté `phil_rules.condition_type` avec son `scope`, ou sans `scope` pour toutes les portées ;
- chaque classe portant `#[AsConditionType]`, qui ajoute cette étiquette par autoconfiguration — pour les portées
  qu'elle nomme, ou pour toutes les portées quand elle n'en nomme aucune.

```php
#[AsConditionType(scopes: ['course.access'])]
final readonly class LessonCompleted implements ConditionType { … }
```

```yaml
services:
    App\Rules\CartTotal:
        tags:
            - { name: phil_rules.condition_type, scope: commerce.price }
```

Une classe qui implémente `ConditionType` sans l'attribut ni l'étiquette reste hors de toutes les portées : un type de
condition écrit pour un genre de règle n'apparaît jamais dans un autre par accident.

`RuleScopes` détient les registres. `read($scope, $definition)` lit une règle par rapport à une portée, à partir de sa
forme JSON ou déjà décodée ; `describe($scope)` énumère les types d'une portée avec leurs opérandes, pour un éditeur
de règles ou la description d'une API.

## Conserver et réviser

`RuleBook` conserve les règles nommées :

```php
use Phil\RulesBundle\Application\RuleBook;

$rule = $rules->define('free-shipping', 'commerce.price', $json, label: 'Free shipping over 50 CAD');
$rule->revision();    // 482913077, par exemple
$rule->fingerprint(); // the SHA-256 of the canonical JSON form
```

`define()` lit la définition par rapport à la portée et conserve sa forme canonique : deux définitions qui disent la
même chose conservent le même texte et la même empreinte. Il refuse :

| Cas | Exception |
|---|---|
| Un nom qui n'est pas composé de lettres ASCII minuscules, de chiffres, de `.`, `_`, `:`, `/` et `-`, de 128 octets au plus, ou une étiquette qui n'est pas du texte UTF-8 sans caractères de contrôle, de 255 octets au plus | `InvalidNamedRule` |
| Une portée que la configuration ne déclare pas | `UnknownScope` |
| Une règle que la portée refuse, ou qui dépasse une limite | les exceptions de phil/rules, `Phil\Rules\Exception\RulesException` |
| Un nom déjà défini dans une autre portée | `RuleScopeMismatch` |
| Une révision autre que celle qui est conservée | `StaleRule` |

Le dernier argument, `$expectedRevision`, est la révision que l'éditeur a lue : `0` pour un nom pas encore défini. Un
formulaire qui modifie une règle la porte depuis la page qu'il a montrée, de sorte que deux personnes qui modifient la
même règle ne s'écrasent pas l'une l'autre : la seconde reçoit `StaleRule`, relit la règle et décide. Le stockage
vérifie la révision une dernière fois quand il écrit, ce qui refuse aussi un changement qu'une autre requête a fait
entre-temps. Conserver la définition et l'étiquette déjà conservées ne change rien et n'augmente aucune révision.

La première révision est un nombre positif quelconque, et chaque changement ajoute un : comparez les révisions, ne
comptez jamais sur 1. Une règle retirée puis redéfinie repart d'un autre nombre : un formulaire ouvert sur l'ancienne est
refusé.

`remove($name, $expectedRevision)` retire une règle à la révision lue. Ce qui la nomme encore lit alors
`UnknownRule`, et le voter refuse.

Chaque changement répartit un événement, avec des identifiants seulement, par le répartiteur d'événements de
l'application : `RuleDefined` (nom, portée, révision, empreinte) et `RuleRemoved` (nom, portée, révision). Un écouteur
qui a besoin de la définition lit la règle par son nom.

## Évaluer

```php
$rules->passes('free-shipping', Facts::of(['total' => $cart->totalCents()]));

$result = $rules->evaluate('free-shipping', $facts);
$result->explanation(); // the leaves that decided, with their path and reason code
```

`rule($name)` renvoie la `Rule` compilée et `scopeOf($name)` sa portée ; `find($name)` renvoie la `NamedRule`
conservée, ou null. Une règle est lue dans le stockage et compilée une fois par requête, puis gardée ; au-delà de
`rules_per_request`, la plus ancienne compilée est oubliée en premier, et toutes le sont entre deux requêtes d'un
worker.

Une règle conservée que sa portée n'accepte plus — un type de condition retiré, un schéma d'opérandes changé, une
limite abaissée, la portée disparue — n'est jamais évaluée : elle lance `BrokenRule`. La définir de nouveau, valide, la
répare.

## Faits

`ScopeFacts::of($scope, $subject, $userIdentifier, $given)` joint les faits de l'appelant à ceux de chaque service qui
implémente `FactProviderInterface`, étiqueté `phil_rules.fact_provider` par autoconfiguration. Un fournisseur renvoie
un tableau vide pour une portée ou un sujet qu'il ne sert pas ; chaque fait est une valeur, ou une fermeture calculée
la première fois qu'une condition la lit, de sorte qu'un fait coûteux qu'aucune condition ne lit n'est jamais calculé.
Un fait que deux sources donnent est refusé avec `ConflictingFact`, plutôt que tranché par l'ordre des étiquettes.

## Le voter

Avec la sécurité de Symfony, l'attribut `rule:<name>` demande une règle nommée, sur n'importe quel sujet :

```php
#[IsGranted('rule:course:intro/prerequisites', subject: 'course')]
```

```twig
{% if is_granted('rule:free-shipping', cart) %}
```

Le voter lit la portée de la règle, rassemble les faits que les fournisseurs donnent sur le sujet et sur la personne
connectée — son identifiant d'utilisateur, ou null pour personne — et accorde l'accès quand la règle tient. Il refuse,
sans lancer d'exception, quand la règle est inconnue ou brisée, quand elle dépasse une limite, ou quand deux
fournisseurs donnent un même fait : une règle absente ferme la porte plutôt que de l'ouvrir. Un refus porte le nom de
la règle et les codes de raison des feuilles qui ont décidé, jamais leurs détails, pour le profileur et le journal des
décisions d'accès.

## Les commandes

| Commande | Effet |
|---|---|
| `phil:rules:lint <scope> <files>…` | Vérifie des fichiers de règles par rapport à une portée et affiche l'empreinte de chaque fichier valide ; échoue quand l'un est refusé. Aucun fichier n'est lu au-delà de `max_bytes`. |
| `phil:rules:list [--scope=…] [--broken]` | Énumère les règles conservées, deux cents à la fois, chacune vérifiée de nouveau par rapport à sa portée ; `--broken` montre seulement les règles brisées et échoue quand il y en a une. |
| `phil:rules:types [--scope=…] [--json]` | Montre les types de conditions de chaque portée et leurs opérandes, un opérande facultatif marqué `?` ; `--json` les affiche pour un éditeur de règles. |

Lancez `phil:rules:list --broken` après avoir retiré un paquet qui apportait des types de conditions, ou avant
d'abaisser une limite.

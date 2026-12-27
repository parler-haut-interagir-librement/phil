<!-- phil-dev source-sha256=0294d994cd1052ce3442d988f38eae2cbc8c758a0946c0cee859eefad9e93aa7 -->
# Installation

## Prérequis

PHP 8.5 ou plus récent avec `ext-intl`, Symfony 8.2.2 ou plus récent, Live Component 3.9.1 et Twig Component 3.8 de
Symfony UX, ou plus récent, Doctrine DBAL 4.5 et ORM 3.7, et twig/intl-extra, dont `format_list` écrit les noms de ceux
qui ont réagi dans la langue de la page. Le bundle enregistre lui-même l'extension de twig/intl-extra, sauf si
TwigExtraBundle est là pour l'enregistrer. La protection CSRF de FrameworkBundle doit être activée : sinon, le conteneur
s'arrête avec un message qui le dit. Le jeton est sans état et n'a besoin d'aucune session.

## La recette Flex

La recette Flex du bundle l'enregistre dans `config/bundles.php`, écrit `config/packages/phil_reactions.yaml`, qui nomme
`App\Reactions\CurrentMember` comme membre, copie cette classe dans `src/Reactions/CurrentMember.php`, et écrit la route du
simple formulaire dans `config/routes/phil_reactions.yaml`. Tant que l'application ne fait pas lire le compte connecté
par la classe, elle ne désigne personne : chaque visiteur voit ce qui est compté, et l'application démarre aussi avec
Symfony Security. La recette vit dans le dépôt de recettes de PHIL, lu une fois que l'application liste ce dépôt dans
`extra.symfony.endpoint` ; sans lui, enregistrez le bundle et écrivez la configuration à la main, comme ci-dessous.

## Le bundle

```php
// config/bundles.php
Phil\UxKitBundle\PhilUxKitBundle::class => ['all' => true],
Phil\ReactionsBundle\PhilReactionsBundle::class => ['all' => true],
```

## La table

Le bundle associe la table `phil_reaction` pour Doctrine : générez une migration, ou laissez les outils de schéma la
créer. L'instant d'une réaction, `reacted_at`, est une colonne `datetime_utc_immutable` : écrit et relu en UTC, quel que soit
le fuseau horaire du serveur ou de la connexion.

```sh
php bin/console doctrine:migrations:diff
```

### Collation des clés

**Les clés se comparent octet par octet**, comme PHP les compare : les réactions d'`Ann` ne sont jamais celles d'`ann`,
ni les compteurs du contenu `page:A` ceux de `page:a`. `BinaryKeysListener` donne à ces champs la collation binaire
quand l'ORM charge leurs métadonnées sur MySQL ou MariaDB ; le mappage lui-même reste le même sur toutes les
plateformes.

| Table | Colonnes en `utf8mb4_bin` sur MySQL et MariaDB |
|---|---|
| `phil_reaction` | `content`, `member_id` |

Sur MySQL et MariaDB, ces colonnes prennent le jeu de caractères `utf8mb4` et la collation `utf8mb4_bin` : la collation
par défaut de MySQL 8, `utf8mb4_0900_ai_ci`, ignore la casse et les accents. PostgreSQL et SQLite comparent déjà les
octets : leurs colonnes gardent la valeur par défaut.

### Mise à niveau depuis 0.3

Avant la 0.4, ces colonnes gardaient la collation par défaut de la connexion sur MySQL et MariaDB.
`doctrine:migrations:diff` écrit la migration qui les amène à `utf8mb4_bin` ; exécutez-la avec
`doctrine:migrations:migrate`. Elle a été essayée sur MySQL 8.4 et MariaDB 11.8. Le serveur réécrit la table et retient
les écritures pendant ce temps : choisissez un moment calme pour une grande. Chaque ligne est gardée. Sur PostgreSQL et
SQLite, le diff n'a rien à écrire.

**Ce que la collation avait déjà confondu reste à réparer.** Quand `ann` réagissait après `Ann`, rien n'était écrit pour
elle, et retirer cette réaction enlevait celle d'`Ann` : elle réagit de nouveau. Les compteurs se lisent des lignes, et
sont justes après la migration. Un effacement fait pour l'un des deux membres avant elle a aussi supprimé les réactions
de l'autre, qui ne reviennent pas de la table.

`utf8mb4_bin` ignore les espaces à la fin d'un texte. Le bundle compare les membres avec leur longueur, pour qu'`ann`
suivi d'une espace ne lise, n'exporte ni n'efface jamais ce qui est à `ann` ; la table garde une seule réaction pour les
deux, avec chaque code sur chaque contenu, et enregistrer le second lève `AlreadyReacted`. Si la table contient déjà les
deux, la migration s'arrête sur `Duplicate entry` sans perdre une ligne ; trouvez-les avant, supprimez ceux qui ont les
espaces, puis relancez-la :

```sql
SELECT RTRIM(content), RTRIM(member_id), code FROM phil_reaction
GROUP BY BINARY RTRIM(content), RTRIM(content), BINARY RTRIM(member_id), RTRIM(member_id), code HAVING COUNT(*) > 1;
```

## Les routes

Le simple formulaire envoie vers une seule route, dont le composant a besoin pour écrire son adresse :

```yaml
# config/routes/phil_reactions.yaml
phil_reactions:
    resource: '@PhilReactionsBundle/config/routes.php'
    prefix: /_reactions
```

## Les recettes

Les gabarits du bundle dessinent les boutons avec deux recettes du kit, installées dans l'application par le Symfony UX
Toolkit, sans rien rendre depuis `vendor/` :

```sh
php bin/console ux:install reaction-button --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
php bin/console ux:install reaction-picker --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
```

Les composants sont trouvés sous le sous-répertoire des composants de la configuration `ux_toolkit`. Dans un
environnement où le Toolkit n'est pas activé, comme l'est souvent la production, répétez-le dans l'option
`phil_ux_kit.components.subdirectory`.

Le kit, dont le bundle est enregistré à côté de celui-ci, avertit d'une recette qui manque à la construction du
conteneur.

## Les contrôleurs Stimulus et la feuille de style

Avec AssetMapperBundle enregistré, le bundle ajoute ses contrôleurs et sa feuille de style aux chemins de l'extension
`asset_mapper`. Symfony Flex active les contrôleurs `reactions` et `picker` de `@phil/reactions-bundle` dans
`assets/controllers.json` à partir du `package.json` du bundle, chargés paresseusement : StimulusBundle charge chacun la
première fois qu'un élément le nomme. Importez la feuille de style :

```js
import 'phil-reactions/reactions.css';
```

Sans rien de tout cela, les réactions fonctionnent tout de même, par leurs simples formulaires.

## Le membre

Le site nomme le service qui donne l'identifiant stable d'un membre, jamais une adresse courriel :

```yaml
# config/packages/phil_reactions.yaml
phil_reactions:
    current_member: App\Reactions\AccountMember
```

Avec Symfony Security, le conteneur n'est pas construit tant que `current_member` n'est pas défini ; `TokenCurrentMember`
sert un site dont les identifiants d'utilisateur sont stables. Un identifiant qui contient `@` est refusé : voyez
[réactions](reactions.md#le-membre).

## Le voter

Chaque réaction est refusée jusqu'à ce qu'un *voter* réponde à l'attribut `phil_reactions.react` : voir
[réactions](reactions.md#qui-peut-réagir). Sans Symfony Security, nommez un `ReactionAccess` et un `CurrentMember`.

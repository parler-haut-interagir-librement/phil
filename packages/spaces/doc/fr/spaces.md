<!-- phil-dev source-sha256=41a0c40c892213657ef3bac83ee1b7214cb9300328434482c24c4d3f1565cae9 -->
<!-- phil-dev source-sha256=0 -->
# Espaces

Un espace est tout lieu de l'application qui active des modules : un groupe, une organisation, un cours. Il est nommé
par un `SpaceRef`, un genre — un nom, comme `group` — et l'identifiant stable que l'application lui donne, de 1 à
191 octets d'UTF-8 imprimable. Les genres sont ceux de l'application ; un module liste ceux auxquels il s'applique.

## Activer et désactiver

```php
$club = new SpaceRef('group', 'chess-club');

$spaces->enable($club, 'members');
$spaces->enable($club, 'forum', ['slow_mode' => true]);   // settings set at the same time
$spaces->disable($club, 'forum');
```

`enable()` refuse un module qui ne s'applique pas au genre de l'espace (`ModuleNotAvailable`) et un module dont les
dépendances ne sont pas actives dans l'espace (`ModuleDependencyMissing`, qui nomme chacune de celles qui manquent).
`disable()` refuse un module dont un module actif de l'espace a encore besoin (`ModuleStillRequired`, qui les nomme) :
l'administrateur désactive d'abord les dépendants.

Un module désactivé perd aussitôt son onglet et ses permissions. Ses réglages restent dans l'état, et son contenu reste
là où son bundle le garde ; l'activer de nouveau rend les deux. Chaque méthode retourne si quelque chose a changé :
activer un module déjà activé avec les mêmes réglages n'enregistre rien et ne diffuse rien.

## Réglages

```php
$spaces->configure($club, 'forum', ['topics_per_page' => '50', 'welcome' => null]);
// ['topics_per_page', 'welcome']: the names of the settings that changed
```

Une valeur est vérifiée d'après sa définition — une chaîne de chiffres venue d'un formulaire devient un entier — et
`null` redonne au réglage sa valeur par défaut. Un réglage que le module ne déclare pas, ou une valeur qu'il refuse,
lance `InvalidSetting` et rien n'est enregistré. Un module peut être configuré avant d'être activé.

## Onglets

```php
$spaces->reorderTabs($club, ['members', 'forum']);
```

Les onglets nommés viennent en premier, dans cet ordre, et les onglets des autres modules actifs suivent dans l'ordre
par défaut du registre. Un module sans onglet est refusé avec `UnknownModule`, un module nommé deux fois avec
`InvalidSpace` ; une liste vide redonne à l'espace l'ordre par défaut. Un onglet nommé dont le module n'est pas actif
n'est pas montré, et reprend sa place quand le module est de nouveau activé.

## Rôles

```php
$spaces->setRoles($club, 'forum.post', ['organizer', 'moderator']);
$spaces->setRoles($club, 'forum.moderate', []);   // no role
$spaces->resetRoles($club, 'forum.post');         // the default roles of the module again
```

Un espace choisit lesquels de ses rôles détiennent une permission, 32 rôles au plus, pour 1 024 permissions au plus ;
une permission qu'aucun module installé ne déclare est refusée avec `UnknownModule`. La bibliothèque ne décide jamais
qui détient un rôle : l'application sait qui organise ou suit un espace, et donne ces rôles quand elle le demande.

## La vue

```php
$view = $spaces->view($club);

$view->activeModules();                         // definitions, by name
$view->isActive('forum');
$view->tabs();                                  // list of SpaceTab: module, route, label
$view->settings('forum');                       // every setting, chosen or default
$view->setting('forum', 'slow_mode');
$view->rolesFor('forum.post');
$view->allows($rolesOfTheMember, 'forum.post');
```

Une vue lit le dépôt de données une seule fois ; chaque question qui suit est une consultation, pour une page qui en
pose plusieurs. Un module est **actif** quand l'espace l'a activé, que l'application l'installe encore, qu'il s'applique
au genre de l'espace et que chaque module qu'il exige est actif lui aussi — si bien qu'un registre qui a changé depuis
la configuration d'un espace ne montre jamais un module sans ses dépendances. `allows()` est faux pour une permission
dont le module n'est pas actif, et pour une permission qu'aucun module installé ne déclare. Une valeur gardée que le
module n'accepte plus — ses bornes ayant été resserrées dans une nouvelle version — se lit comme la valeur par défaut.

## Versions et changements concurrents

Chaque changement lit l'état, s'applique et enregistre le résultat à la version suivante, en disant au dépôt de données
quelle version il a lue. Quand un autre changement a été enregistré entre-temps, le dépôt refuse avec
`ConcurrentModification` et rien n'est enregistré ni diffusé : l'appelant relit et décide si le changement a encore du
sens. Les événements ne partent qu'après l'enregistrement :

| Événement | Après |
|---|---|
| `Event\ModuleEnabled` | l'activation d'un module |
| `Event\ModuleDisabled` | la désactivation d'un module |
| `Event\ModuleConfigured` | un changement de réglages, avec leurs noms, jamais leurs valeurs |
| `Event\TabsReordered` | un changement de l'ordre des onglets |
| `Event\PermissionRolesChanged` | le choix ou la remise à zéro des rôles d'une permission |

Chacun porte le genre et l'identifiant de l'espace et le nom du module ou de la permission, rien d'autre.

## Conserver un espace

`Contract\SpaceStoreInterface` a trois méthodes : `find()` l'état d'un espace ou `null`, `save()` quand la version
gardée est encore celle qui a été lue — une comparaison suivie d'une écriture, par un verrou de ligne ou par un
`UPDATE … WHERE version = ?` conditionnel — et `remove()` quand le groupe ou l'organisation est supprimé, ce
qu'appelle `Spaces::forget()`.

`SpaceStateCodec` écrit un état comme un seul document JSON et le relit :

```json
{"format":1,"space":{"kind":"group","id":"chess-club"},"version":3,
 "modules":{"forum":{"enabled":true,"settings":{"slow_mode":true}}},
 "tabs":["members","forum"],"roles":{"forum.post":["organizer","moderator"]}}
```

La lecture est stricte et bornée — 1 Mio, 256 modules, 64 réglages chacun, des textes de 10 000 caractères, 1 024
permissions de 32 rôles chacune, une clé inconnue refusée — de sorte qu'une ligne modifiée à la main n'atteint jamais
les lectures ; tout le reste lance `InvalidSpaceState`. Il n'a besoin d'aucun registre : un module que l'application
n'installe plus est gardé tel qu'il a été enregistré, et la vue l'ignore.

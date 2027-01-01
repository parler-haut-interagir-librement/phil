<!-- phil-dev source-sha256=ea7d0e1cd26bd247dfc95c9f778d62db04d3f67519256c9c93e2127131e7ead1 -->
# Administration et copies de travail

L'administration modifie et publie les contenus depuis un tableau de bord. Ses écrans passent par les services
d'application du bundle — `ContentManager`, `WorkingCopies`, `PublicationSchedule` —, de sorte qu'ils valident,
refusent, répartissent les événements de page et écrivent exactement comme la console et PHP. Un tableau de bord
EasyAdmin y mène.

## L'activer

```yaml
# config/packages/phil_content.yaml
phil_content:
    admin:
        enabled: true
        role: ROLE_EDITOR
        layout: admin/content_layout.html.twig   # a template of the back office, with "title" and "content" blocks
        timezone: America/Toronto

# config/routes/phil_content_admin.yaml
phil_content_admin:
    resource: '@PhilContentBundle/config/routes_admin.php'
    prefix: /admin/contents
```

Les routes se placent derrière le pare-feu de l'application ; chaque écran redemande `admin.role`, puis le droit de ce
qu'il montre ou fait ([droits](#droits)). L'administration a besoin de SecurityBundle avec la protection CSRF (`framework.csrf_protection`), et de `symfony/translation` pour ses
libellés, dans le domaine `phil_content`, en anglais et en français.

Dans le tableau de bord EasyAdmin :

```php
use Phil\ContentBundle\Infrastructure\EasyAdmin\ContentAdmin;

public function configureMenuItems(): iterable
{
    yield MenuItem::linkToDashboard('Dashboard', 'fa fa-home');
    yield from ContentAdmin::menuItems();
}
```

`ContentAdmin::menuItems()` a besoin de `easycorp/easyadmin-bundle` ; les écrans eux-mêmes n'en ont pas besoin.

## Les écrans

| Route | Chemin sous le préfixe | Fait |
|---|---|---|
| `phil_content_admin_list` | `/` | Chaque genre de `phil_content.roots`, ses contenus et, par locale, la place du brouillon, sa version et la version servie aux lecteurs |
| `phil_content_admin_create` | `/new/{resourceKey}` | Crée un contenu du genre dans une locale, avec son slug, puis ouvre son écran de modification |
| `phil_content_admin_edit` | `/{reference}/{locale}` | L'écran de modification d'un contenu dans une locale |
| `phil_content_admin_autosave` | `/{reference}/{locale}/autosave` | Garde le formulaire de modification comme enregistrement automatique de l'auteur ; répond 204, ou 422 avec la raison |
| `phil_content_admin_history` | `/{reference}/{locale}/history` | Les publications de la locale, la plus récente d'abord ; avec `?from=1&to=2`, les champs normalisés qui diffèrent entre ces deux versions (`ContentArchive::compare()`) |

L'écran de modification montre les champs que donnent les capacités du brouillon — gabarit, slug, titre, résumé, titre
de référencement, description et URL canonique, le format du texte et le texte, et les trois indicateurs de
référencement — et ses boutons :

| Bouton | Fait |
|---|---|
| Enregistrer le brouillon | `ContentManager::edit()` ; l'enregistrement automatique de l'auteur est écarté |
| Publier | `ContentManager::editAndPublish()` : enregistre et publie, ou ne fait ni l'un ni l'autre. Un corps que la conversion en UJO ne garde pas entier est refusé : l'écran liste ce qui serait perdu, et publie une fois « publier quand même » coché |
| Mettre hors ligne | `ContentManager::unpublish()` |
| Écarter les modifications | `ContentManager::removeDraft()` |
| Planifier, annuler ce qui est planifié | `PublicationSchedule::schedule()` et `cancel()`, à un moment de `admin.timezone` ; montrés seulement quand une planification est installée. Une publication est approuvée avec le brouillon montré : s'il a changé depuis, elle n'est pas planifiée |
| Enregistrer comme brouillon nommé, l'utiliser, le supprimer | `WorkingCopies::saveNamed()`, `applyNamed()`, `deleteNamed()` |
| Les restaurer, les écarter | `WorkingCopies::applyAutosave()` et `discardAutosave()` sur l'enregistrement automatique de l'auteur |
| Supprimer pour de bon | `ContentManager::delete()` : chaque locale, version, copie de travail et adresse du contenu ; puis la liste |

- **Un refus montre sa raison** et garde ce qui a été saisi, avec la réponse 422 : un slug pris, une valeur refusée,
  une publication qui perd du contenu.
- **Seuls les champs modifiés sont écrits**, quand on enregistre ou publie l'écran et quand on utilise une copie de
  travail : une valeur commune aux locales n'est pas recopiée sur la locale, qui continue de la suivre, et une case que
  personne n'a réglée reste sans réglage.
- **Deux personnes sur un même brouillon** : chaque formulaire porte la `revision` du brouillon qu'il montre. Quand
  quelqu'un d'autre a modifié le brouillon depuis, enregistrer, publier, écarter les modifications, utiliser un brouillon
  nommé ou restaurer un enregistrement automatique est refusé, avec la réponse 422, et rien n'est écrit. L'écran garde ce
  qui a été saisi, liste chaque champ dont le brouillon dit autre chose, et prend la nouvelle révision : enregistrer de
  nouveau est alors un choix. Un gabarit de l'application qui remplace `@PhilContent/admin/edit.html.twig` garde le champ
  caché `revision` ; un formulaire qui en est dépourvu est refusé de la même façon.
- **Ce qui est planifié** est listé pour toute personne qui peut enregistrer ou publier le contenu. Un brouillon modifié
  après la planification de sa publication n'est pas mis en ligne : la liste le dit, et une personne qui peut publier le
  planifie de nouveau ([publication.md](publication.md#publication-planifiée)).
- **Un moment dans l'heure qui se répète**, quand on recule l'heure, est son premier passage, dans tous les fuseaux ; un
  moment dans l'heure sautée au printemps est refusé.
- **Chaque formulaire porte un jeton CSRF** d'identifiant `phil_content_admin` ; un formulaire qui en est dépourvu reçoit
  la réponse 400.
- **Chaque écran est servi `no-store`.**
- **L'auteur** est l'identifiant d'utilisateur du jeton de sécurité ; une requête sans utilisateur connecté est refusée.

## Droits

Chaque genre de `phil_content.roots` donne sept droits, chacun à un rôle de `phil_content.permissions`
([configuration.md](configuration.md#permissions)) ; un droit qu'un genre omet demande `admin.role`, si bien qu'une
application qui n'en configure aucun garde un seul rôle pour tout. `ContentVoter` les décide comme les attributs de
`Infrastructure\Security\ContentPermission`, demandés sur une `ContentReference`, ou sur une clé de ressource pour le
genre seul :

| Droit | Attribut | L'administration le demande pour |
|---|---|---|
| `view` | `phil_content.view` | lister le genre et chacun de ses contenus, ouvrir l'écran de modification |
| `create` | `phil_content.create` | ouvrir l'écran de création et créer (sur le genre) |
| `save` | `phil_content.save` | enregistrer, écarter les modifications, garder et appliquer des brouillons nommés, l'enregistrement automatique et sa restauration |
| `delete` | `phil_content.delete` | supprimer pour de bon |
| `publish` | `phil_content.publish` | publier (avec `save`), mettre hors ligne, planifier et annuler |
| `history` | `phil_content.history` | lire l'historique et comparer deux versions (avec `view`) |
| `others` | `phil_content.others` | faire l'une de ces choses sur un contenu qui n'est pas celui de l'utilisateur |

```yaml
phil_content:
    admin:
        enabled: true
        role: ROLE_EDITOR
    permissions:
        static_page:
            create: ROLE_CHIEF
            publish: ROLE_CHIEF
            delete: ROLE_CHIEF
            history: ROLE_CHIEF
            others: ROLE_CHIEF
```

- **Un contenu est celui de l'utilisateur** quand `Application\Contract\ContentOwners` nomme son identifiant
  d'utilisateur ([extension-points.md](extension-points.md#contentowners)). Sans implémentation, ou pour un contenu
  auquel elle répond `null`, chaque contenu est celui de quelqu'un d'autre, et `others` est demandé sur chacun.
- **Un droit refusé reçoit la réponse 403**, et l'écran ne montre ni bouton ni lien pour lui : un éditeur sans
  `publish` ne voit pas « Publier », sans `history` pas « Historique ».
- **L'historique est celui des éditeurs, pour chaque genre.** Une version remplacée garde ce que le contenu disait
  alors, que ses lecteurs ne sont peut-être plus censés lire : l'écran demande `history`. L'archive publique de
  `phil_content.archives` ([publication.md](publication.md)) reste lisible par tous, comme ses genres le déclarent.
- **Hors de l'administration**, un contrôleur de l'application demande les mêmes droits :

```php
use Phil\ContentBundle\Infrastructure\Security\ContentPermission;

$this->denyAccessUnlessGranted(ContentPermission::Publish->value, $reference);
```

Un genre qui n'est pas une racine n'est pas décidé par `ContentVoter` : il est refusé, à moins qu'un autre *voter* ne le
permette. Les commandes de la console s'exécutent sans utilisateur et ne demandent aucun droit.

## Copies de travail

Une copie de travail est un ensemble de données soumises gardé à côté du brouillon d'une locale, et écrit dans celui-ci
seulement quand un rédacteur l'applique. Elle est stockée dans la table `phil_content_working_copy`
([storage.md](storage.md#copies-de-travail)).

| Genre | Appartient à | Gardé |
|---|---|---|
| Enregistrement automatique | un auteur, lu par personne d'autre | pendant que l'auteur écrit, en remplaçant le précédent ; retiré une fois appliqué, ou quand l'auteur enregistre ou publie le brouillon |
| Brouillon nommé | le contenu, lu par chaque rédacteur | sous un nom de 1 à 100 caractères, remplacé quand on l'enregistre de nouveau sous le même nom ; reste une fois appliqué |

`Application\Editing\WorkingCopies` :

| Méthode | Fait |
|---|---|
| `autosave(ContentReference, $locale, string $author, array $data): WorkingCopy` | garde l'enregistrement automatique de l'auteur |
| `autosaved(ContentReference, $locale, string $author): ?WorkingCopy` | l'enregistrement automatique de l'auteur |
| `discardAutosave(ContentReference, $locale, string $author)` | le retire, s'il y en a un |
| `applyAutosave(ContentReference, $locale, string $author, ?string $revision = null)` | l'écrit dans le brouillon par `ContentManager::edit()`, puis le retire |
| `saveNamed(ContentReference, $locale, string $name, string $author, array $data): WorkingCopy` | garde un brouillon nommé |
| `named(ContentReference, $locale): list<WorkingCopy>` | les brouillons nommés, par nom |
| `applyNamed(ContentReference, $locale, string $name, ?string $revision = null)` | écrit un brouillon nommé dans le brouillon |
| `deleteNamed(ContentReference, $locale, string $name)` | le retire |

- Les données sont les données soumises du pipeline ([pipeline.md](pipeline.md#données-soumises)), 256 Kio de JSON au
  plus ; elles sont validées à l'application, comme n'importe quelle modification. Avec une `$revision`, elles
  s'appliquent à ce brouillon seulement ([content-manager.md](content-manager.md#deux-rédacteurs-sur-un-même-brouillon)).
- Un contenu qui n'existe pas, ou une locale non servie, est refusé avant que rien ne soit gardé. Un enregistrement
  automatique ou un brouillon nommé absent donne une `ContentNotFound`.
- `ContentManager::delete()` retire avec le contenu ses copies de travail, et l'effacement d'une de ses versions les
  retire aussi ([publication.md](publication.md#effacer-une-version)).

## Les données d'un auteur

Une copie de travail nomme son auteur, par l'identifiant d'utilisateur du jeton de sécurité. Avec `phil/privacy-bundle`
dans le noyau, `Infrastructure\Privacy\ContentPrivacy` répond pour le module `content` à ses demandes d'accès et
d'effacement :

| Copie de travail | Export | Effacement |
|---|---|---|
| Enregistrement automatique | contenu, locale, date et données | supprimé : personne d'autre ne le lit |
| Brouillon nommé que la personne a enregistré en dernier | de même, avec son nom | reste avec le contenu pour ses autres rédacteurs, sans le nom de la personne |

- **Le sujet de la demande est ce même identifiant d'utilisateur.** Une application dont les demandes nomment les
  personnes autrement — un numéro de compte, quand on se connecte par adresse courriel — écrit son propre exportateur et
  son propre effaceur sur `Application\Editing\AuthorPrivacy` : `export(string $author)` et `forget(string $author)`.
- Un identifiant qui a changé laisse les anciennes copies sous l'ancien identifiant : demandez les deux.
- Ce que le texte d'un contenu dit d'une personne ne se trouve pas par son identifiant : effacez la version qui le dit
  ([publication.md](publication.md#effacer-une-version)).

## Le contrôleur d'enregistrement automatique

Le formulaire de modification porte le contrôleur Stimulus `phil--content-bundle--autosave`, servi depuis `assets/` par
les conventions de Symfony UX (AssetMapper ou Webpack Encore). Une fois que la saisie s'arrête pendant `delay`
millisecondes — 2000 par défaut —, il envoie le formulaire, ses champs et son jeton CSRF, à la route d'enregistrement
automatique ; un enregistrement s'exécute à la fois, et une modification faite entre-temps est enregistrée après lui.
L'attribut `data-autosave-state` du formulaire dit `saving`, `saved` ou `failed`, pour un style ou une région vivante.
Rien n'est gardé dans le navigateur.

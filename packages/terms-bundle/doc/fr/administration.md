<!-- phil-dev source-sha256=39e57a87be50c580b3d168622e25b231f00cd9dc9d10d1e22b9b39d048aea12b -->
# Administration

Avec `admin.enabled`, les routes de `config/routes/admin.php` — ou, dans une interface d'administration EasyAdmin,
celles du tableau de bord ([plus bas](#dans-une-interface-dadministration-easyadmin)) :

| Route | Page |
|---|---|
| `phil_terms_admin_list` | Les politiques, si chacune est requise et renouvelée, et leurs versions avec leurs moments, leur indicateur de changement important et leurs locales |
| `phil_terms_admin_publish` | Le formulaire qui publie la version suivante d'une politique |

Le formulaire demande le texte dans chacune des `locales` — une locale laissée vide est omise —, le format, le moment
de l'entrée en vigueur dans le `timezone` — vide ou passé, la version entre en vigueur à sa publication — et si le
changement est important, case non cochée par défaut. Une version publiée n'est jamais modifiée : une correction est la
version suivante.

Les moments sont gardés en UTC ; la liste les montre dans le `timezone`, que ses tableaux nomment dans leur légende.

Elle exige Twig, `security.authorization_checker` et `security.csrf.token_manager` ; le traducteur donne ses mots dans
la langue de l'utilisateur.

## Les recettes du kit

Les pages dessinent leurs parties avec les recettes du kit, du kit PHIL UX ou du kit Shadcn
([Installation](installation.md#installer-les-recettes-du-kit)) : une `Alert` pour une version publiée ou un refus, un
`Badge` pour dire si une politique est requise, un `Button` qui mène au formulaire, une `Table` des versions et, sur le
formulaire, un `Field` avec son `Field:Label` autour de chaque contrôle — `NativeSelect` pour le format, `Textarea` pour
chaque texte, `Input` pour le moment et la licence, `Checkbox` pour l'indicateur de changement important — et son
`Field:Description`. Seules les propriétés que les deux kits partagent sont passées, et aucun gabarit n'écrit un mot de sa
main.

## Rôle et jeton

Chaque page vérifie `admin.role` ; un utilisateur qui ne l'a pas se heurte au pare-feu, comme sur toute page refusée.
Le formulaire porte un jeton CSRF d'identifiant `phil_terms` ; un formulaire sans jeton valide est refusé avec un
`400`. Un refus — aucun texte, un document qui n'est pas en UJO, un moment illisible, un numéro pris entre-temps — est
affiché sur le formulaire avec un `422`, le brouillon étant conservé.

## Mise en page

Hors d'une interface d'administration EasyAdmin, les pages étendent `admin.layout`, un gabarit qui définit les blocs
`title` et `content`. La valeur par défaut est une page HTML dépouillée qui demande aux robots de ne pas l'indexer ; une
application qui a sa propre interface d'administration la fait pointer vers un gabarit de celle-ci. Sur un tableau de
bord EasyAdmin, `admin.layout` ne sert pas : voir plus bas.

Chaque page reçoit aussi `routes`, le nom de route de chaque page par `list` et `publish` : ceux du bundle, ou ceux du
tableau de bord. Une page que l'application remplace dans `templates/bundles/PhilTermsBundle/` fait ses liens par
`routes`, afin qu'ils restent sur le tableau de bord dans une interface d'administration.

## Dans une interface d'administration EasyAdmin

Quand EasyAdminBundle (5.11.2 ou plus récent) est enregistré, le bundle greffe les mêmes pages sur chaque tableau de
bord par `#[AdminRoute]`, avec le même rôle, le même jeton, les mêmes refus et les mêmes formulaires. EasyAdmin nomme
leurs routes d'après celle du tableau de bord :

| Route sous le tableau de bord `admin` | Chemin sous celui du tableau de bord | Même page que |
|---|---|---|
| `admin_terms_list` | `/terms` | `phil_terms_admin_list` |
| `admin_terms_publish` | `/terms/{policy}/publish` | `phil_terms_admin_publish` |

Sur ces routes, les pages sont rendues dans `@PhilTerms/easyadmin/layout.html.twig`, avec le menu et le thème du
tableau de bord : le `title` de la page devient le titre de la page et son `content` le bloc `main` d'EasyAdmin ; la
page garde son propre titre, et l'en-tête de contenu d'EasyAdmin est donc omis. Leurs liens et la redirection après une
publication restent sur les routes du même tableau de bord. Importer `config/routes/admin.php` devient alors
facultatif : sans EasyAdmin, ou pour des pages hors de l'interface d'administration, les routes du bundle fonctionnent
comme avant.

Le menu du tableau de bord pointe vers la liste :

```php
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use Phil\TermsBundle\Infrastructure\EasyAdmin\TermsAdmin;

public function configureMenuItems(): iterable
{
    yield MenuItem::section('Legal');
    yield TermsAdmin::menuItem();
}
```

`TermsAdmin::menuItem()` est `MenuItem::linkTo(TermsAdminController::class)` sur l'action `list`, avec le libellé
`menu.terms` du domaine `phil_terms` et l'icône `fa fa-file-contract`, que ses arguments changent.
`TermsAdmin::menuItems()` donne le même lien dans une liste. Couvrez le chemin du tableau de bord par le pare-feu, comme
pour toute page de l'interface d'administration ; chaque page vérifie toujours `admin.role`.

<!-- phil-dev source-sha256=7676acc079ff9d597be073ebd76128b4738f5b361ff2a79a2d6674e7358415d4 -->
# EasyAdmin

Avec `easycorp/easyadmin-bundle`, le bundle enregistre `MediaFieldConfigurator`, et `MediaField` montre une propriété
qui contient un média (une colonne `phil_media`) dans un contrôleur CRUD :

```php
use Phil\MediaBundle\Infrastructure\EasyAdmin\MediaField;

public function configureFields(string $pageName): iterable
{
    yield TextField::new('title');
    yield MediaField::new('cover')->setCollection('covers');
}
```

| Page | Ce qu'elle montre |
|---|---|
| Liste et détail | La vignette du média (le format `admin_thumbnail`), ou l'extension de son fichier, et son nom ; `None` quand la propriété est vide ou que le média n'existe plus |
| Création et modification | `MediaPickerType` : le fichier choisi, un bouton qui ouvre le sélecteur de l'explorateur dans une boîte de dialogue, et un bouton qui vide le champ |

`setCollection()` ouvre le sélecteur sur une collection, sauf si les options de formulaire du champ en nomment déjà
une. Le sélecteur est la liste de l'explorateur greffé sur le tableau de bord de la page, dont les routes ne demandent
aucun import : chargez les contrôleurs Stimulus du bundle sur les pages du tableau de bord ; avec AssetMapper, ajoutez
au tableau de bord l'entrée d'importmap de l'amorce Stimulus de l'application par `configureAssets()`. Associez la
propriété à la contrainte `MediaFile` pour limiter ce qui peut être choisi.

## L'explorateur dans l'interface d'administration

Quand EasyAdminBundle est enregistré, le bundle greffe l'explorateur de fichiers sur chaque tableau de bord par
`#[AdminRoute]` : `MediaAdminController` porte l'attribut, et le bundle ne lui ajoute l'étiquette
`ea.admin_route_controller` qu'alors. La même liste, les mêmes formulaires, le même accès et les mêmes jetons CSRF sans
état répondent sous des routes qu'EasyAdmin nomme d'après celle du tableau de bord (`/admin/media` et
`admin_media_index`, `admin_media_upload`, `admin_media_collection`, `admin_media_rename`, `admin_media_move`,
`admin_media_attachments` et `admin_media_delete` sous un tableau de bord dont la route est `admin` à `/admin`), et
chaque téléversement, renommage, déplacement et suppression passe toujours par `MediaLibrary` : une suppression
interroge donc d'abord les enregistrements qui montrent le média.

`MediaAdmin::menuItem()` y lie le menu du tableau de bord, par `MenuItem::linkTo()` sur l'action `index` :

```php
use Phil\MediaBundle\Infrastructure\EasyAdmin\MediaAdmin;

public function configureMenuItems(): iterable
{
    yield MenuItem::section('Content');
    yield MediaAdmin::menuItem();                                    // "Media", fa fa-photo-film
    yield MediaAdmin::menuItem('Covers', 'fa fa-image', 'covers');   // opened on a collection
}
```

Le libellé peut être un `TranslatableInterface`. Sur un tableau de bord, les pages sont rendues dans
`@PhilMedia/easyadmin/layout.html.twig`, qui met chaque page dans la page de contenu d'EasyAdmin (son titre comme celui
de la page, son contenu comme bloc principal, son propre titre à la place de l'en-tête de contenu d'EasyAdmin) :
`phil_media.admin.layout` n'y sert donc pas. Leurs liens, leurs formulaires et le `303` qui suit un changement vont aux
routes du même tableau de bord. Le `configureAssets()` du tableau de bord apporte les contrôleurs Stimulus de
l'explorateur et les styles que l'application donne à ses classes `phil-media-*` :

```php
public function configureAssets(): Assets
{
    return Assets::new()->addAssetMapperEntry('app');
}
```

Les routes propres de l'explorateur restent telles quelles, sans EasyAdmin : importez-les seulement là où l'explorateur
répond hors d'un tableau de bord, et pour un `MediaPickerType` montré hors d'un tableau de bord, dont le sélecteur
s'ouvre sur `phil_media_admin` : voir [L'explorateur de fichiers](admin.md). Le pare-feu du tableau de bord protège ses routes, et l'explorateur demande
toujours `phil_media.admin.attribute`.

L'intégration est facultative : sans EasyAdmin, rien n'en est branché et rien n'en est chargé.

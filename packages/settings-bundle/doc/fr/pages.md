<!-- phil-dev source-sha256=022f452342a8ba4aa045d217350f41dafb3aa512f7c9586cd9232ee784cdf45b -->
# Les pages de réglages

## Les préférences et les réglages du site

Le bundle a deux pages, une section à la fois. Chacune est un formulaire produit à partir des réglages de la section :

| Route | Affiche | À |
|---|---|---|
| `phil_settings_preferences` | Les réglages d'utilisateur de la section | L'utilisateur courant ; à un visiteur, les réglages conservés pour les visiteurs |
| `phil_settings_site` | Les réglages du site de la section | Les utilisateurs du rôle de chaque réglage, `site_role` par défaut |

Dans une interface d'administration EasyAdmin, les réglages du site sont aussi greffés sur ses tableaux de bord
([plus bas](#dans-une-interface-dadministration-easyadmin)).

Sans section, une page redirige vers sa première. Une section qu'elle n'affiche pas donne une `404`. Une page qui n'a
rien à afficher donne un accès refusé, qui envoie un visiteur à la page de connexion. Un formulaire valide enregistre,
puis redirige vers sa section avec `?saved=1`, pour qu'un rechargement n'enregistre rien deux fois. Une valeur refusée
affiche de nouveau le formulaire avec son erreur, dans une `422`. Les pages sont envoyées avec
`Cache-Control: no-store, private`.

## L'aperçu

À côté de son bouton d'enregistrement, le formulaire a un bouton d'aperçu, nommé `phil_settings_preview`. Un formulaire
valide soumis par lui n'enregistre rien et ne pose aucun témoin : la page revient, dans une `200`, avec le formulaire tel
qu'il a été soumis et, pour chaque réglage de la section, sa valeur actuelle et celle que lui donnerait l'enregistrement,
les réglages qui changeraient étant marqués. Les valeurs se lisent comme les gens les choisissent — un choix par son
libellé, un booléen par oui ou non, un texte ou une liste vide dite comme telle. Une valeur refusée affiche son erreur
comme le ferait un enregistrement, dans une `422`. Enregistrer, c'est alors appuyer sur le bouton d'enregistrement du
même formulaire.

Chaque valeur dit d'où elle vient : choisie, gardée dans ce navigateur pour le témoin d'un visiteur, ou par défaut.
Une valeur ramenée à sa valeur par défaut se lit comme la valeur par défaut une fois enregistrée : qui réinitialise un
réglage voit quelle valeur reprend la main, celle de la déclaration et non celle qu'il retire. Une valeur inchangée
garde sa provenance, y compris une valeur conservée plus tôt qui égale la valeur par défaut d'aujourd'hui.

`Settings::preview()` donne la même comparaison à une page de l'application, sous forme de liste de `SettingPreview`
dont `currentSource` et `proposedSource` sont des cas de `ValueSource`.

## Le formulaire

Chaque réglage est un champ nommé d'après sa clé, les points remplacés par des traits d'union, et libellé par ses clés
de traduction : une case à cocher, un champ numérique avec ses bornes, un champ texte avec sa longueur, des boutons
radio ou des cases à cocher. Les champs ne portent aucune classe propre : la feuille de style sans classes de
`phil/ux-css` les habille. Une valeur refusée est une erreur sur son champ, écrite dans la langue du lecteur à partir
du domaine `phil_settings`, en anglais et en français.

Le formulaire se nomme `phil_settings`, ce qui est l'identifiant de son jeton CSRF. Le bundle l'ajoute aux jetons sans
état de FrameworkBundle : la protection vérifie l'origine de la requête et n'a besoin d'aucune session. Un visiteur
peut donc enregistrer ses préférences d'affichage sans session. Le conteneur refuse de se construire quand les
formulaires sont utilisés sans leur protection CSRF.

## Le gabarit

Hors d'un tableau de bord EasyAdmin, les pages sont rendues par `template`. `@PhilSettings/settings.html.twig`, la
valeur par défaut, est une page autonome ; une application fournit le sien, qui étend sa mise en page et inclut la
partie dont le bundle produit le rendu :

```twig
{# templates/settings.html.twig #}
{% extends 'base.html.twig' %}

{% block title %}{{ ('phil_settings.title.' ~ scope)|trans({}, 'phil_settings') }}{% endblock %}

{% block body %}
    {{ include('@PhilSettings/_settings.html.twig') }}
{% endblock %}
```

| Variable | Contient |
|---|---|
| `form` | La vue du formulaire |
| `sections` | Chaque section affichée : `key`, `label`, `translation_domain`, `url`, `current` |
| `section` | La `SectionDefinition` courante |
| `scope` | `user` ou `site` |
| `saved` | Si le dernier changement a été enregistré |
| `preview` | Les réglages de la section avant un enregistrement, vide sauf aperçu : `key`, `label`, `translation_domain`, `current`, `proposed`, `changed`, `current_source` et `proposed_source`, une valeur étant des parties, chacune un `message` avec son `domain` de traduction, ou un texte quand le domaine est nul, et une provenance `stored`, `cookie` ou `default`, traduite par `phil_settings.source.<provenance>` |

La partie affiche les sections dans un `nav` dont le lien courant porte `aria-current="page"`, puis le titre et l'aide
de la section, l'état une fois enregistré, l'aperçu sous forme de tableau, et le formulaire avec ses deux boutons.

## Dans une interface d'administration EasyAdmin

Quand EasyAdminBundle (5.11.2 ou plus récent) est enregistré, le bundle greffe la page des réglages du site sur chaque
tableau de bord par `#[AdminRoute]`, avec les mêmes sections, les mêmes rôles, les mêmes refus, le même formulaire et le
même aperçu. EasyAdmin nomme sa route d'après celle du tableau de bord :

| Route sous le tableau de bord `admin` | Chemin sous celui du tableau de bord | Même page que |
|---|---|---|
| `admin_settings_site` | `/settings/{section}` | `phil_settings_site` |

Sur cette route, la page est rendue dans `@PhilSettings/easyadmin/layout.html.twig`, avec le menu et le thème du
tableau de bord, au lieu de `template` : le titre de la page devient celui de la page d'EasyAdmin, et la partie dont le
bundle produit le rendu, sous son propre titre, le bloc `main` d'EasyAdmin ; l'en-tête de contenu d'EasyAdmin est omis.
Les liens entre les sections et les redirections — vers la première section, après un enregistrement — restent sur la
route du même tableau de bord. Importer `config/routes/site.php` devient alors facultatif : sans EasyAdmin, ou pour une
page hors de l'interface d'administration, la route du bundle fonctionne comme avant. Les préférences ne sont pas
greffées : elles appartiennent aux utilisateurs, et gardent leur route et `template`.

Le menu du tableau de bord pointe vers la page :

```php
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use Phil\SettingsBundle\Infrastructure\EasyAdmin\SettingsAdmin;

public function configureMenuItems(): iterable
{
    yield MenuItem::section('Site');
    yield SettingsAdmin::menuItem();
}
```

`SettingsAdmin::menuItem()` est `MenuItem::linkTo(SettingsController::class)` sur l'action `site`, avec le libellé
`phil_settings.title.site` du domaine `phil_settings` et l'icône `fa fa-sliders`, que ses arguments changent.
`SettingsAdmin::menuItems()` donne le même lien dans une liste. Couvrez le chemin du tableau de bord par le pare-feu,
comme pour toute page de l'interface d'administration ; chaque réglage n'est toujours montré qu'aux utilisateurs de son
rôle.

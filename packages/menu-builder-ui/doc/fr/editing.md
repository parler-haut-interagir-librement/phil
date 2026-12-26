<!-- phil-dev source-sha256=e9bdcd8010b21dcfd8c7253f3467ed45a9aea2cad6aec6a413eec9ff37be8b2f -->
# Modifier un menu

La route `phil_menu_builder_ui_index` liste les menus que la personne peut modifier, et `phil_menu_builder_ui_edit` en
ouvre un. Rien n'est public avant le bouton *Enregistrer*.

## Déplacer un élément

Un élément se déplace toujours avec tout ce qu'il contient.

| Déplacement | Bouton | Sur la poignée |
|---|---|---|
| Avant l'élément du dessus, au même niveau | *Monter* | Flèche vers le haut |
| Après l'élément du dessous, au même niveau | *Descendre* | Flèche vers le bas |
| Sous l'élément du dessus, en dernier | *Ranger sous l'élément du dessus* | Flèche vers la droite |
| Hors de l'élément qui le contient, juste après | *Sortir d'un niveau* | Flèche vers la gauche |

Dans une page écrite de droite à gauche, les flèches gauche et droite sont inversées. La poignée se glisse aussi : de
haut en bas pour la place, de côté pour le niveau. La touche Échap remet l'élément à sa place.

Chaque déplacement est annoncé dans une région dynamique : la position, le niveau, et l'élément qui le contient. Un
bouton qui ne peut rien faire reste accessible au clavier, et dit pourquoi quand on le presse.

Retirer un élément garde ce qu'il contenait, un niveau plus haut.

Sans JavaScript, il n'y a pas de poignée ; chaque bouton envoie le formulaire, et la page se redessine avec les
changements, pas encore enregistrés. *Ajouter*, *Chercher* et *Aperçu* fonctionnent toujours ainsi.

## Qui peut modifier

Les pages demandent à la sécurité de Symfony l'attribut `phil_menu_builder_ui.attribute` sur le `StoredMenu`. Avec un
rôle, chaque personne qui l'a modifie tous les menus. Pour une règle par menu, donnez l'attribut d'un voteur :

```php
namespace App\Security;

use Phil\MenuBuilderUi\Application\StoredMenu;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * @extends Voter<string, StoredMenu>
 */
final class MenuVoter extends Voter
{
    public function __construct(private readonly AccessDecisionManagerInterface $decisions)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return 'EDIT_MENU' === $attribute && $subject instanceof StoredMenu;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        return 'footer' === $subject->name() && $this->decisions->decide($token, ['ROLE_EDITOR']);
    }
}
```

`MenuEditor` ne demande rien : vérifiez l'accès vous-même quand vous l'appelez depuis votre code.

## Avant d'enregistrer

- Chaque élément a besoin d'un libellé dans la première langue.
- Chaque destination doit encore exister. La page mène aux éléments à corriger.
- Personne d'autre ne doit avoir enregistré le menu depuis l'ouverture de la page. Sinon rien n'est enregistré, et la
  page garde les changements à l'écran pour qu'on les refasse sur la nouvelle version.

## Limites

| Quoi | Limite |
|---|---|
| Les éléments d'un menu | 200 |
| Les niveaux | 5, ou le `$maxLevels` du menu |
| Un libellé | 200 caractères |

PHP laisse tomber les champs d'un formulaire au-delà de `max_input_vars`, 1000 par défaut. Un élément prend deux champs,
et un de plus par langue : 200 éléments passent avec deux langues, environ 80 avec dix. La page prévient avant la limite,
et refuse un menu qui arrive sans sa fin plutôt que d'en enregistrer la moitié.

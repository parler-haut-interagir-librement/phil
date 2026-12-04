<!-- phil-dev source-sha256=45afd0c221d16eda9e56454284339aff6f688557450e56aba863141cf1745772 -->
# Contexte

Une mise en page déclare les variables de contexte que ses conditions peuvent lire à côté de ses poignées : une
permission de la personne, un réglage de l'organisation, l'état de l'enregistrement. `LayoutContext` donne leurs valeurs
pour un formulaire, lues dans l'ordre :

1. l'option `context` du formulaire ;
2. les variables des `permissions` de la configuration, et celles des fournisseurs de l'application ;
3. `null`.

Seules les variables que déclare la mise en page sont lues ; toute autre clé est ignorée. Chaque valeur est un
scalaire, `null` ou une liste de ceux-ci, les valeurs que les conditions lisent pareil au serveur et dans le
navigateur ; toute autre valeur est refusée par une `InvalidContext`.

## Permissions

```yaml
phil_field_layout:
    permissions:
        is_staff: ROLE_ADMIN
        can_price: COURSE_PRICE
```

Chaque variable est vraie quand Symfony Security accorde son attribut à la personne, fausse autrement, et fausse pour
toutes les variables dans une application sans Security.

## Fournisseurs

Un service qui implémente `ContextProviderInterface`, autoconfiguré avec l'étiquette
`phil_field_layout.context_provider`, donne les valeurs qu'il connaît parmi les variables demandées :

```php
use Phil\FieldLayoutBundle\Application\Contract\ContextProviderInterface;

final readonly class PlanContext implements ContextProviderInterface
{
    public function __construct(private CurrentOrganisation $organisation)
    {
    }

    public function values(array $names): array
    {
        return \in_array('plan', $names, true) ? ['plan' => $this->organisation->plan()] : [];
    }
}
```

Un fournisseur n'est interrogé que pour les variables que l'option du formulaire omet, et seulement s'il y en a. Une
variable appartient à un seul fournisseur : deux qui donnent la même sont refusés par une `InvalidContext`. Un
fournisseur ne garde aucun état entre les requêtes.

## Dans le navigateur

Le navigateur ne lit que les contrôles du formulaire, et une variable de contexte n'en est pas un. Les conditions que le
formulaire écrit sur son élément pour les contrôleurs ont le contexte écrit dedans : chaque `{"var": name}` qui lit une
variable de contexte devient sa valeur, et chaque nom de `missing` ou de `missing_some` qui est une variable de contexte
ayant une valeur est retiré, `missing_some` en demandant alors autant de moins. Les valeurs sont donc visibles dans la
source de la page : une variable de contexte porte ce dont les conditions ont besoin, jamais un secret.

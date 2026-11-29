<!-- phil-dev source-sha256=4cb03e4fd4d5786e1c98a79136aba28846618669a1d1664db90a1f1fceb58429 -->
# Visibilité

Chaque champ dit qui voit sa valeur :

| Visibilité | Vue par | Écrite par |
|---|---|---|
| `Public` | tous ceux qui voient l'enregistrement | quiconque modifie l'enregistrement |
| `Internal` | le public du personnel seulement : jamais une page publique, un flux ou une exportation | le public du personnel |
| `Restricted` | quiconque détient la `permission` du champ, quel que soit le public | les mêmes personnes |
| `Secret` | personne : jamais relue | le public du personnel |

Un champ réservé nomme sa permission ; aucun autre champ n'en a une. Un champ à formule n'est jamais modifié, et jamais
secret.

## Exposition

`Exposure` répond pour une personne et un public. L'application adapte sa propre sécurité à
`PermissionCheckerInterface` — un rôle, un attribut de voter, l'appartenance à un groupe — et choisit le public de la
page qu'elle construit : `Audience::Public` pour les membres et les visiteurs, `Audience::Staff` pour les gens qui
gèrent le site.

```php
use Phil\CustomFields\Audience;
use Phil\CustomFields\Exposure;
use Phil\CustomFields\PermissionCheckerInterface;

final readonly class SecurityPermissions implements PermissionCheckerInterface
{
    public function __construct(private AuthorizationCheckerInterface $security)
    {
    }

    public function isGranted(string $permission): bool
    {
        return $this->security->isGranted($permission);
    }
}

$exposure = new Exposure(new SecurityPermissions($security), Audience::Public);

$exposure->visibleFields($fieldSet);    // the fields of a page, in display order
$exposure->editableFields($fieldSet);   // the fields of an edit form
$exposure->values($record);             // the values of a page, a feed or an export, by key
```

`values()` omet tout champ que la personne ne peut pas voir ; une valeur secrète n'y figure jamais. Construisez une
exposition par requête : elle garde le vérificateur de permissions de la personne.

## Secrets

Un champ secret — un code d'accès, une clé de licence, un identifiant d'un autre système — s'écrit comme tout autre
champ et est vérifié par le validateur, puis gardé à part : `Record::get()` le refuse, `Record::stored()` l'omet, et
`Record::secrets()` le donne à l'application, pour un stockage qui le chiffre. `Record::secret()` en lit un pour l'usage
propre de l'application, jamais pour une page. Une formule ne lit jamais un champ secret.

## Ce que les formules peuvent montrer

Une formule montre ce qu'elle lit. À la construction d'un ensemble de champs, chaque formule est vérifiée :

- elle ne lit jamais un champ secret ;
- chaque champ qu'elle lit qui n'est pas public est vu par les mêmes personnes — tous internes, ou tous réservés à une
  même permission —, et la formule a cette même visibilité ;
- une formule qui ne lit que des champs publics peut être publique, ou plus restreinte.

Une marge publique calculée à partir d'un coût interne, ou une formule de salaire visible par une autre permission, est
refusée avec `InvalidDefinition` à la construction de l'ensemble de champs, avant qu'aucune valeur ne soit montrée.

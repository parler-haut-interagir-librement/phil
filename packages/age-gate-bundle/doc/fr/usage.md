<!-- phil-dev source-sha256=6a9a7ace483f9c570409694cd7842dfabb74f9798adc78b2274e24a8ecc42f89 -->
# Utilisation

## Le contenu restreint

Un contenu nomme son âge minimal en implémentant `AgeRestrictedInterface` :

```php
use Phil\AgeGateBundle\Application\Contract\AgeRestrictedInterface;

final class Table implements AgeRestrictedInterface
{
    public function minimumAge(): int
    {
        return $this->minimumAge; // 0, or one of phil_age_gate.thresholds
    }
}
```

Un âge minimal peut aussi être donné en entier. Celui qui n'est ni 0 ni un seuil lève `InvalidAgeBracket` de
phil/age-gate : aucune réponse ne pourrait le trancher, et l'erreur est celle de l'application.

## Ce que décide la barrière

`AgeCheck::decide()`, le voteur et `phil_age_gate()` rendent la même décision, d'après le signal du visiteur pour la
visite :

| Décision | Quand | Ce que montre la page |
|---|---|---|
| `allowed` | L'âge minimal vaut 0, ou la tranche l'atteint. | Le contenu. |
| `refused` | La tranche est sous l'âge minimal. | Un refus ; le formulaire disparaît pour la visite. |
| `signal-needed` | Le visiteur n'a pas répondu. | `phil_age_gate_form()`. |
| `undetermined` | La tranche chevauche l'âge minimal : elle vient d'ailleurs, ou un seuil a été ajouté depuis la réponse. | Un refus, ou un signal plus fort. |

## Le voteur

```php
$this->denyAccessUnlessGranted(AgeGateVoter::ATTRIBUTE, $table);
```

```twig
{% if is_granted('PHIL_AGE_GATE', table) %}…{% endif %}
```

Le voteur s'abstient pour tout autre attribut, et pour un sujet qui n'est ni un entier ni un `AgeRestrictedInterface`.
Il n'accorde que `allowed` ; la raison de son vote nomme la décision, comme `The age gate decided "signal-needed".`. Le
compte connecté n'y joue aucun rôle.

## Les fonctions Twig

`phil_age_gate(contenu)` écrit la valeur de la décision, pour une page qui montre le contenu, un refus ou le
formulaire :

```twig
{% set decision = phil_age_gate(table) %}
{% if decision == 'allowed' %}…{% elseif decision == 'signal-needed' %}{{ phil_age_gate_form() }}{% else %}…{% endif %}
```

`phil_age_gate_form()` écrit le formulaire neutre tant que le visiteur n'a donné aucun signal, et rien ensuite. Il ne
prend aucun contenu : chaque tranche du site est offerte, dans l'ordre, aucune cochée, avec une seule question et un
seul bouton, pour que le formulaire ne dise jamais quelle réponse ouvre la page. Les mots viennent du catalogue
`phil_age_gate`, en anglais et en français : « Moins de 14 ans », « De 14 à 17 ans », « 18 ans et plus » ; une tranche
d'une seule année s'écrit comme cette année.

## La réponse

Le formulaire est envoyé à la route `phil_age_gate_declaration` avec un jeton CSRF :

| Envoyé | Ce qui arrive |
|---|---|
| Une tranche que le site offre | Elle devient le signal du visiteur pour la visite, à moins qu'un signal tienne déjà : revenir en arrière pour répondre de nouveau ne change rien. |
| Toute autre chose | 422 ; rien n'est gardé. |
| Aucun jeton valide | 403 ; rien n'est gardé. |

Le visiteur est ensuite renvoyé, par un 303, à la page d'où il a répondu, quand c'est un chemin du site ; vers `/`
sinon, pour que le formulaire ne puisse envoyer personne ailleurs.

## Un signal venu d'ailleurs

Une tranche obtenue d'une plateforme ou d'une preuve d'âge remplace une déclaration quand sa méthode est plus forte.
Donnez-la à `AgeDeclarations::accept()`, un service public :

```php
$declarations->accept(new AgeSignal(AgeBracket::between(18, null), AssuranceMethod::Verification, $clock->now()));
```

Le voteur et les fonctions en décident alors, sans changement.

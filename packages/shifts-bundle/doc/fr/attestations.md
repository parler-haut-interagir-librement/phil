<!-- phil-dev source-sha256=f3048b14f7cdf3e5b10c9a9d6083242b6ac33b978dee313dc94412f3b776d94c -->
# Attestations et vérification des antécédents

Un rôle peut demander des attestations à ses bénévoles — une carte de premiers soins, un certificat d'hygiène
alimentaire — et, s'il se fait auprès de mineurs, une vérification des antécédents. Le bundle refuse le bénévole à qui
elles manquent par chaque chemin vers un quart : l'inscription, l'intérêt, l'affectation par un coordonnateur,
l'attribution et le tableau d'échange. Un coordonnateur ne passe pas outre. Les règles, et ce que la librairie garde,
sont celles de [phil/shifts](https://github.com/ph-il/shifts/blob/main/doc/fr/attestations.md).

## L'activer

```yaml
phil_shifts:
    attestations:
        required:
            ROLE_FIRST_AID: [first-aid-card]
            ROLE_KIDS_CORNER: [food-handling]
        roles_with_minors: [ROLE_KIDS_CORNER]
        check_months: 36
        notice_days: 30
```

Un rôle est celui qu'un quart exige. Un rôle listé nulle part ne demande rien ; avec les valeurs par défaut, rien n'est
demandé. Un rôle ou un type qui n'est pas un identifiant, ou le type `background-check`, est refusé à la construction
du conteneur.

## Consigner

`Application\Attestations` consigne ce qu'un coordonnateur a vu :

```php
$attestations->record('ada', 'first-aid-card', $issuedAt, $expiresAt); // replaces the one of that kind
$attestations->revoke('ada', 'first-aid-card');
$attestations->recordCheck('ada', $checkedAt, CheckResult::Cleared);    // replaces the previous check
$attestations->missing('ada', $shift);                                 // ['background-check']
```

D'une vérification des antécédents, seuls sa date et son résultat sont stockés : ni le rapport, ni ce qu'il a trouvé,
ni qui l'a faite. Une vérification datée après maintenant est refusée. Retirer une attestation, ou consigner une
vérification défavorable, ne retire personne d'un quart qu'il tient ; un coordonnateur le retire au besoin.

Le bundle n'a pas encore de page pour les consigner : une application appelle le service depuis son propre écran ou
sa commande.

## Avis et purge

Lancez la commande une fois par jour :

```shell
php bin/console phil:shifts:attestations
```

Elle répartit d'abord un `ExpiryNotice` — le bénévole, le type, `background-check` pour une vérification, et l'instant
— pour chaque attestation et chaque vérification favorable qui expire dans les `notice_days`, une seule fois : un
renouvellement est de nouveau signalé. Un écouteur de l'application envoie le message ; l'avis ne contient aucune
adresse. Elle efface ensuite les attestations et les vérifications expirées, pour que rien ne survive à ce pour quoi
on le gardait. Une vérification expire `check_months` après sa date, selon la politique du jour : la raccourcir purge
les vérifications plus anciennes au passage suivant.

```php
#[AsEventListener]
final readonly class TellVolunteer
{
    public function __invoke(ExpiryNotice $notice): void
    {
        // Send the message to $notice->volunteer.
    }
}
```

## Les données d'un bénévole

L'export de phil/privacy-bundle contient les attestations du bénévole — type, délivrance, expiration — et la date et
le résultat de sa vérification ; l'effacement les supprime, avec les tables `phil_shifts_attestations` et
`phil_shifts_background_checks` dans son rapport.

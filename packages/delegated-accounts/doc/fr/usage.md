<!-- phil-dev source-sha256=06de3b4b18e746cbed1776b985ecbc7d543b083cd0b4c241f5d84968575d195b -->
# Utilisation

## Accorder une délégation

Une délégation nomme son genre, l'acteur, le sujet, les droits exacts qu'elle transmet et sa fenêtre. La fenêtre est
semi-ouverte : la délégation tient dès son début et ne tient plus à sa fin.

```php
$delegation = Delegation::until(
    id: 'd-42',
    kind: DelegationKind::Assistant,
    actorId: 'camille',
    subjectId: 'front-desk',
    rights: ['checkin.scan', 'tickets.sell'],
    startsAt: new DateTimeImmutable('2026-12-12 16:00'),
    endsAt: new DateTimeImmutable('2026-12-12 18:00'),
    grantedBy: 'manager',
    grantedAt: $now,
    context: 'festival-2026',
);

$accounts->grant($delegation, grantorRights: $rightsOfTheManagerOverTheDesk);
```

`grant()` refuse avec `DelegationRefused` quand il manque un droit à qui accorde ; `missingRights` les liste, pour les
montrer avant l'envoi d'une invitation. Il refuse aussi une délégation qui ne nomme aucun droit : une délégation, quels
que soient ses droits, suffit pour changer de compte dans une session. Il ne connaît qui accorde que par les droits
qu'on lui donne : l'application vérifie elle-même qui peut accorder sur quel compte, avant de les calculer.

`defaultRights()` donne ce que transmet qui accorde sans rien choisir : ses propres droits, moins `payment`,
`account.erase` et `identity.sign-in`. Ces trois-là ne sont accordés qu'avec `allowWithheldRights: true` ; une
application change la liste par l'argument `withheldRights` du constructeur.

`revoke()` met fin à une délégation au moment donné, maintenant ou plus tard. De deux révocations, la plus proche
l'emporte : un accès qui devait finir vendredi est coupé mardi par un second `revoke()`.

Les droits sont des noms en minuscules reliés par des points, des soulignés ou des tirets. `may()` vérifie un droit
exact ; `Rights::matching()` lit un motif avec `*`, pour lister les actions qu'une page affiche, jamais pour en
décider une.

Une délégation qui nomme un contexte ne tient que dans ce contexte : la bénévole d'un festival n'agit pas pour
l'accueil d'un autre. Une délégation sans contexte tient dans tous.

Quand la source d'une délégation n'a pas donné de fin, comme la réponse incomplète d'un fournisseur, gardez-la avec
`Delegation::withUnknownEnd()` : son état se lit `EndUnknown`, une liste la montre comme telle, et elle ne tient
jamais.

## Changer de compte dans une session

```php
$accounts->switchTo($sessionId, $signedInAccountId, 'front-desk', $now);
$current = $accounts->actingAs($sessionId, $signedInAccountId, $now);
$accounts->switchBack($sessionId, $signedInAccountId);
```

`switchTo()` vérifie que le compte au nom duquel la session agit peut agir pour le nouveau à ce moment. `actingAs()`
revérifie chaque maillon de la chaîne : quand l'un ne tient plus, la session revient au compte connecté. Une session
agit par un seul compte par défaut ; l'argument `chainLimit` monte jusqu'à 5, la limite de la revendication `act` de
phil/identity-provider-bundle. Un compte déjà dans la chaîne est refusé, pour qu'une chaîne ne boucle jamais.

Montrez les deux identités pendant que la personne agit pour un autre compte — « Camille, pour l'accueil » — avec un
lien de retour. Un `SwitchListener` est averti de chaque changement, pour que l'application oublie ce qu'elle avait en
cache du compte quitté : un droit retiré pendant que la personne était ailleurs a disparu à son retour.

## La revendication `act`

Un jeton nomme le compte représenté dans `sub` et qui agit dans `act` ; il ne porte ni les droits exacts de la
délégation, ni son contexte. Le client qui le reçoit ouvre une session ordinaire du compte représenté, avec tout ce que
ce compte peut y faire. Se connecter ailleurs est donc un droit à part, `identity.sign-in`
(`DelegatedAccounts::SIGN_IN_RIGHT`), retenu par défaut, et une délégation qui nomme un contexte ne le donne jamais.

phil/identity-provider-bundle pose deux questions à son port `Delegations` ; `DelegatedAccounts` répond aux deux.
`phil/delegated-accounts-bundle` branche cet adaptateur ; sans le bundle, écrivez-le dans l'application :

```php
use Phil\DelegatedAccounts\DelegatedAccounts;
use Phil\IdentityProviderBundle\Application\Contract\Delegations;

final readonly class AccountDelegations implements Delegations
{
    public function __construct(private DelegatedAccounts $accounts)
    {
    }

    public function actingFor(string $accountId, ?string $sessionId): array
    {
        return $this->accounts->actingFor($accountId, $sessionId);
    }

    public function allows(string $actorId, string $subjectId, DateTimeImmutable $at): bool
    {
        return $this->accounts->may($actorId, $subjectId, DelegatedAccounts::SIGN_IN_RIGHT, $at);
    }
}
```

## Tuteurs

Une délégation `Guardian` ne tient que tant que le `Contract\Minors` de l'application dit que le sujet est mineur ; un
âge inconnu compte comme non mineur. Implémentez-le sur phil/guardian-consent, qui garde le jour où un membre devient
majeur plutôt que sa date de naissance. Appelez `handOver()` ce jour-là : les délégations des tuteurs sont révoquées
au nom du titulaire du compte, et le compte reste le sien, avec ses données.

## Quarts et historique

```php
$ending = $accounts->endingDuring($shiftStart, $shiftEnd, context: 'festival-2026');
$history = $accounts->history('front-desk', $now);
```

`endingDuring()` liste les délégations qui tiennent pendant le quart et s'arrêtent avant sa fin, par leur échéance ou
une révocation, la plus proche d'abord. Avant un quart de 16 h à 20 h, un accès qui finit à 18 h est listé ; un accès
sans fin, un autre jusqu'à 21 h et un qui finit à 20 h ne le sont pas. `history()` liste les délégations sur un compte
qui ont expiré ou ont été révoquées à ce moment, la plus récente d'abord.

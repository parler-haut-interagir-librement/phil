<!-- phil-dev source-sha256=39b5c98c23ab21a41194ec9826816fa330e49aa9e575281b7866eb66270db60d -->
# Règles d'accès

Tout chemin vers l'information passe par `SafetyInfoVault`. Chaque méthode reçoit l'identifiant d'une personne que
l'application a déjà authentifiée : le coffre décide ce que cette personne peut faire, jamais qui elle est. Un
identifiant compte de 1 à 255 octets sans caractère de contrôle ; utilisez un identifiant stable, jamais une adresse
courriel.

## Les chemins

| Chemin | Qui | Quand | Journalisé | Événement |
|---|---|---|---|---|
| `submit()` | Le participant | Jusqu'à la fermeture de la fenêtre de l'événement | Non | `SafetyInfoSubmitted` |
| `readOwn()` | Le participant | En tout temps, tant que l'enregistrement existe | Non | Aucun |
| `copy()` | Le participant, à sa demande | Jusqu'à la fermeture de la fenêtre de l'événement vers lequel il copie | Non | `SafetyInfoSubmitted` |
| `renew()` | Le participant, qui accepte une nouvelle date | Jusqu'à la fermeture de la fenêtre de l'événement | Non | Aucun |
| `erase()` | Le participant | En tout temps | Non | `SafetyInfoErased` |
| `readingsOf()` | Le participant | En tout temps | Non | Aucun |
| `read()` | `Role::Responsible` de l'événement | Tant que sa fenêtre est ouverte | Oui, avant l'ouverture | `SafetyInfoRead` |
| `breakGlass()` | `Role::Staff` ou `Role::Responsible` | Tant que sa fenêtre est ouverte, avec une raison de 10 à 500 caractères | Oui, avec la raison, avant l'ouverture | `SafetyInfoRead` avec `AccessReason::BreakGlass` |
| `awaitingAgreement()` | L'application, pour savoir à qui demander | En tout temps | Non | Aucun |
| `purge()` | Une tâche planifiée | En tout temps | Non | Aucun |

L'application n'appelle `readOwn()`, `copy()`, `renew()`, `erase()` et `readingsOf()` qu'avec l'identifiant de la
personne connectée : ces chemins lui font confiance pour être le participant.

## La fenêtre d'accès

`Contract\AccessWindows` donne à chaque événement une `AccessWindow` : de `opensAt`, inclus, à `closesAt`, exclu. Un
événement sans fenêtre n'accepte ni soumission ni lecture. Un enregistrement est gardé jusqu'à la fermeture de la
fenêtre, puis `purge()` le supprime ; un participant peut l'effacer avant.

## Un événement qui change de date

Le participant a accepté une date : la fermeture de la fenêtre au moment où il a soumis.

- **Reporté** : l'information part toujours à cette date, sauf si le participant accepte la nouvelle. Passé cette date,
  `read()` et `breakGlass()` retournent `null`, comme si rien n'avait été envoyé, même avant le passage de la purge.
- **Avancé** : `purge()` lit la fenêtre actuelle et supprime l'information une fois cette fenêtre fermée. Rien n'est
  demandé à personne.
- **Désormais sans fenêtre** : personne ne lit l'information, et elle part à la date acceptée. Appelez `erase()` pour
  chaque participant afin qu'elle parte plus tôt.

Quand un événement est reporté, l'application redemande leur accord aux participants, avant l'ancienne date :

```php
$after = null;

while ([] !== $participants = $vault->awaitingAgreement('event-42', 500, $after)) {
    foreach ($participants as $participant) {
        // write to them, with a link to a page that shows the new date
    }

    $after = $participant;
}
```

La page garde la date qu'elle a montrée, et la redonne quand le participant accepte :

```php
$vault->renew('event-42', 'member-7', $shownDate);
```

L'information est alors gardée jusqu'à cette date, jamais au-delà de la fermeture de la fenêtre. Si l'événement a encore
été reporté entre-temps, le participant revient sur la liste. Un participant qui ne répond pas n'a rien à faire.

## Ce que dit un refus

`read()` et `breakGlass()` refusent avec `Exception\AccessDenied`, dont le message est le même quelle que soit la
raison : une personne sans le rôle, une fenêtre fermée, un événement sans fenêtre. Une lecture refusée n'écrit rien au
journal et ne déclenche aucun événement.

Un responsable qui peut lire apprend qu'un participant n'a rien envoyé : la méthode retourne `null`, et rien n'est
journalisé puisque rien n'a été lu.

## Le journal

Le coffre écrit un `AccessRecord` dans `Contract\AccessJournal` avant d'ouvrir l'information. Un journal qui lance une
exception arrête la lecture : aucun texte en clair ne quitte le coffre sans sa trace. Le journal est gardé à part de
l'information et survit à sa purge, pendant la durée que lui donne le calendrier de conservation de l'application. Le
participant le lit par `readingsOf()`, du plus récent au plus ancien, de 1 à 500 enregistrements à la fois.

## Le bris de glace

Un membre de l'équipe qui fait face à une urgence lit l'information avec `breakGlass()` et une raison. La raison va au
journal, jamais à l'événement ; l'événement `SafetyInfoRead` porte `AccessReason::BreakGlass`, et un écouteur avise les
responsables de l'événement, qui lisent la raison dans le journal.

## Les événements

Chaque événement ne porte que des identifiants — l'événement, le participant, le lecteur, la raison de l'accès —,
jamais un champ de l'information. Un écouteur lit ce dont il a besoin auprès de l'application.

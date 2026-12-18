<!-- phil-dev source-sha256=a1850bc64b0ce6fe81e0e18470ace6b7e595555fc56e910e7abea1e356621818 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/listings` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

### Modifié

- Exige `phil/ddd` 0.1, le vocabulaire commun des bibliothèques et des bundles qui modélisent un domaine.
  `InvalidListing`, `ResponseRefused` et `ForbiddenTransition` implémentent `Phil\Ddd\Exception\DomainError` : une
  application les attrape avec les autres erreurs du domaine d'un seul `catch`. `UnknownKind`, un genre pour lequel la
  configuration ne déclare aucune politique, reste tel quel.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- `ListingId`, `MemberId` et `ResponseId` : des identifiants que choisit l'application, de 1 à 64 lettres ASCII,
  chiffres, `.`, `_`, `:` ou `-`, sans donnée personnelle.
- `ListingKind` et `ModerationReason` : des clés ASCII en minuscules d'au plus 64 octets.
- `Title` : de l'UTF-8 valide, les blancs ramenés à un seul, aucun caractère de contrôle ni de format, de 1 à 120
  caractères, l'entrée bornée à 2048 octets avant qu'aucun motif ne s'exécute.
- `Location` : en ligne, ou une zone montrée à tous avec un lieu exact montré seulement à l'auteur et aux répondants
  acceptés ; `approximate()`.
- `Criterion` — un choix d'au plus 32 valeurs, une plage d'entiers ou un indicateur — et `Criteria`, au plus 32 par
  annonce, un par nom ; `meets()` dit si les critères d'une annonce satisfont ceux que veut une recherche.
- `KindPolicy` : la durée de vie, le rappel, la prolongation et le nombre de prolongations en jours, la `Moderation`
  avant ou après la publication, les signalements qui masquent une annonce, l'âge minimum, si la sorte accepte des
  réponses et combien de réponses ouvertes, chaque nombre borné ; `KindPolicies`, les politiques par sorte, chaque sorte
  déclarée une fois.
- `Listing` et `ListingStatus` : la vie d'une annonce en transitions pures — `draft()`, `submit()`, `approve()`,
  `reject()`, `remove()`, `report()`, `edit()`, `extend()`, `close()`, `at()`, `markReminded()` —, `isVisibleAt()`,
  `needsReminderAt()`, `admitsAge()`, `locationFor()` et `restore()` ; l'âge minimum est le plus élevé de celui de
  l'annonce et de celui de la sorte.
- `Response` et `ResponseStatus` : une réponse sans message, en attente, acceptée, déclinée ou retirée ;
  `permitsContact()` seulement une fois que les deux membres consentent.
- `Responder` et `Refusal` : qui peut répondre — une annonce visible d'une sorte qui accepte des réponses, jamais son
  auteur, aucun blocage dans un sens ni dans l'autre, l'âge minimum, une réponse ouverte par membre, la borne de
  réponses ouvertes de la sorte — et l'acceptation de l'auteur, refusée quand l'annonce n'est plus visible, après un
  blocage, ou quand le répondant ne satisfait plus l'âge minimum.
- `BlockList`, `MemberAges` et `ResponseStore`, les ports qu'implémente l'application.
- `ListingsException`, implémentée par `InvalidListing`, `ForbiddenTransition`, `UnknownKind` et `ResponseRefused`.
- Le banc d'essai de la satisfaction des critères d'une recherche, de la visibilité d'une annonce, d'un titre et d'un
  ensemble de critères.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.

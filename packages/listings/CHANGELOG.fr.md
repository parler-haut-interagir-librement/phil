<!-- phil-dev source-sha256=5139f80459e5203c628574bcf0a074e40a648aa77334f2bd96be2abb77fa71f6 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/listings` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.1-alpha.

### Modifié

- La documentation dit que `Listing::$location` contient le lieu exact, pour l'enregistrement : montrez `locationFor()`.

## 0.2.0-alpha - 2026-12-26

### Sécurité

- Une annonce expirée d'un genre modéré avant publication retourne à `pending_review` quand elle est modifiée, comme une
  annonce publiée. Elle restait expirée, et `extend()` montrait ensuite le nouveau texte à tous sans qu'un modérateur
  l'ait lu. Une annonce modifiée pendant qu'elle était expirée, sous une version antérieure, est encore stockée comme
  `expired` : un modérateur devrait lire celles-là avant qu'elles soient prolongées.
- `Responder::respond()` refuse un identifiant déjà pris, avec le nouveau `Refusal::IdentifierTaken`. Il écrivait la
  nouvelle réponse par-dessus l'ancienne, même celle d'un autre membre, deux requêtes au même instant comprises. La même
  réponse envoyée deux fois par son membre reste `already_responded` tant que la première est ouverte.

### Ajouté

- `KindPolicy` prend `editHours`, 24 par défaut : combien de temps l'auteur peut réécrire une annonce une fois publiée,
  null pour aucune limite. `Listing::editByAuthor()` l'y tient, `isEditableByAuthorAt()` dit à la page s'il faut montrer
  le bouton, et `edit()` reste à l'équipe, quel que soit l'âge de l'annonce.
- `Listing::relaunch()` : l'auteur publie de nouveau l'annonce pour toute la durée de vie de son genre, et peut la
  modifier encore. Cela compte comme une prolongation.

### Modifié

- **Rupture :** `ResponseStore` gagne `add()`, qui écrit une nouvelle réponse sauf si son identifiant est pris, en une
  seule étape, et dit s'il l'a fait ; `respond()` l'appelle au lieu de `save()`. Ajoutez-le à votre magasin : un
  `INSERT` qui répond false quand la clé unique le refuse.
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

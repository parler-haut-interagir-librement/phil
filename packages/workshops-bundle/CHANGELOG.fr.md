<!-- phil-dev source-sha256=0b78695ee02a2dc0e7b79c37fcad414de3fdcaa94a7a42e5b343916a73996d02 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/workshops-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.1-alpha.

### Modifié

- Les dépendances de développement prennent `phil/waitlist-bundle` 0.3, la version mineure qu'ouvre sa branche
  principale, et aucune plus ancienne.

### Sécurité

- Refuse `phil/waitlist-bundle` avant la 0.3.0-alpha quand il est installé, où MySQL donnait à un participant
  l'inscription d'un autre ; les versions antérieures ne sont plus acceptées.

## 0.1.0-alpha - 2026-11-27

### Ajouté

- `Workshop`, `WorkshopSession` et `Registration`, mappés dans Doctrine de façon autonome, leurs moments en UTC et
  rendus sur l'horloge de la séance ; chaque valeur bornée, un participant étant un identifiant et jamais une adresse
  courriel.
- `Workshops` : crée des ateliers ; planifie, déplace, redimensionne et annule des séances ; inscrit et annule sous le
  verrou de la séance ; compte les places avec `SeatCount`. S'inscrire deux fois rend la même inscription ; une
  inscription ne prend que les places libres que personne ne réclame, et la capacité ne descend jamais sous les places
  prises et offertes.
- Le port `SeatClaims` : les places libres que réclame une liste d'attente, offertes ou demandées par ceux qui
  attendent.
- L'intégration facultative de `phil/waitlist-bundle`, dans `Integration\Waitlist` : une liste d'attente par séance,
  `SessionWaitlists` pour s'y joindre et accepter ses offres en inscriptions confirmées, `WaitlistSeatClaims`, et
  l'écouteur qui équilibre la liste quand des places se libèrent ou qu'une entrée la quitte, et la ferme quand la séance
  est annulée.
- Les refus, `RefusalReason`, et les statuts en anglais et en français par `RefusalMessages`.
- Les événements `RegistrationConfirmed`, `RegistrationCancelled`, `SessionResized`, `SessionRescheduled` et
  `SessionCancelled`, avec des identifiants seulement.
- Les options `max_seats` et `waitlist`, et la recette Flex.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.

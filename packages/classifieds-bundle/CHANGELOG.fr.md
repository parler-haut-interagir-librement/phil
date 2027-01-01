<!-- phil-dev source-sha256=c5fc42ab0813a6a205b3185adf9f4e84556b227575f5b2bfd46f361dd1ef6f92 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/classifieds-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.2-alpha.

### Modifié

- Les exigences de développement acceptent `phil/calendar-bundle` 0.6, la version mineure qu'ouvre sa branche
  principale, en plus de 0.5.
- Accepte `phil/media-bundle` 0.9, la version mineure qu'ouvre sa branche principale, ainsi que 0.8.

## 0.1.1-alpha - 2026-12-29

### Sécurité

- Refuse `phil/calendar-bundle` avant la 0.5.0-alpha quand il est installé, où MySQL laissait un membre lire et effacer
  le calendrier d'un autre ; les versions antérieures ne sont plus acceptées.

## 0.1.0-alpha - 2026-12-26

### Ajouté

- Les petites annonces sur `phil/listings` : brouillons, publication pendant 30 jours, modification pendant 24 heures,
  prolongation, relance et fermeture comme vendue, donnée, échangée ou retirée.
- Les catégories dans la configuration, chacune avec ses propres champs, un âge minimum et un avertissement qui mène à la
  liste officielle des rappels.
- Les prix : un montant de `phil/money`, à donner, à échanger ou à convenir.
- Les photos gardées par `phil/media-bundle`, chacune avec un texte qui dit ce qu'elle montre, servies sans les
  métadonnées du fichier.
- La remise pendant un événement de `phil/calendar-bundle`, avec les heures où l'auteur y est.
- Les lieux publics que le site propose pour la remise, zones de rencontre neutres comprises ; une annonce en nomme
  jusqu'à cinq.
- Les réponses que l'auteur accepte ou refuse ; le lieu exact montré seulement aux membres acceptés.
- Une recherche par catégorie, champ, prix, secteur, événement et mots, sans les annonces des membres bloqués ou suspendus.
- La modération avant ou après la publication, et les signalements qui cachent une annonce.
- Les commandes `phil:classifieds:sweep` et `phil:classifieds:purge`.
- Le `Product` et l'`Offer` schema.org d'une annonce.
- Les demandes d'accès et d'effacement de `phil/privacy-bundle`.
- Des gabarits accessibles et des messages en anglais et en français, avec un rappel des fraudes courantes ;
  `classified_covers()` lit les photos d'une liste entière d'un coup.
- Un événement pour chaque message que l'application envoie aux membres.
- Une recette Flex, qui laisse le bundle éteint tant que l'application n'a pas donné les blocages et les âges de ses
  membres.

<!-- phil-dev source-sha256=134666006d9d52d3ec44625528a82135097b836cf488a41d157a7e2b2399d8eb -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/elections-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.1-alpha.

### Modifié

- Exige `phil/poll-bundle` 0.6, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.2.0-alpha - 2026-12-26

### Ajouté

- Quand `phil/privacy-bundle` 0.6.4 ou plus récent est installé, `ElectionsPrivacy` se joint aux demandes d'une
  personne : l'export des élections qu'elle a créées, de ses candidatures et de ses décisions, et leur effacement.
  `ElectionMaintenance::export()` donne les mêmes données à une application qui ne l'a pas.

### Modifié

- **Rupture** : `ElectionRepository` liste ce qu'un membre a fait, par `createdBy()`, `candidaciesOf()` et
  `decidedBy()` : votre propre stockage réalise les trois.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.

### Corrigé

- Plusieurs candidats d'une même élection peuvent être oubliés : chaque candidature passe à un remplaçant à elle, le
  remplaçant suivi de l'identifiant de la candidature. Le deuxième effacement échouait sur la clé unique des
  candidatures, à chaque nouvel essai.
- Un membre qui envoie son bulletin deux fois apprend toujours qu'il a voté, par `AlreadyVoted` : `Ballots::vote()`
  disait le scrutin fermé quand le deuxième clic arrivait après la fermeture, ou les choix invalides quand ils l'étaient.

## 0.1.1-alpha - 2026-12-22

### Sécurité

- Exige `phil/poll-bundle` 0.5.0-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.1.0-alpha - 2026-12-18

### Ajouté

- `PhilElectionsBundle` et sa configuration `phil_elections` : le stockage (`doctrine` ou `memory`), la connexion, la
  politique ou les gestionnaires, gestionnaires de portée et scrutateurs configurés, le type de membre, les candidatures
  qu'une élection garde au plus, la décoration de la politique de phil/poll-bundle et le remplaçant d'un membre effacé.
- Des élections d'une portée pourvoyant de 1 à 20 sièges, créées en brouillon, révisées et reprogrammées jusqu'à
  l'ouverture de leurs candidatures, annoncées, annulées avec un motif public, supprimées en brouillon, annoncées ou
  terminées ; un calendrier de quatre instants UTC sur un an au plus, avec une primaire au besoin.
- `ElectionCycle`, qui fait passer les élections par leurs phases — candidatures, questionnaire, primaire, scrutin,
  dépouillement — une seule fois même avec deux workers, les plus en retard d'abord ; la commande
  `phil:elections:advance`, qui l'applique depuis une planification.
- La primaire, tenue quand plus de candidats sont en lice que ses finalistes : un sondage de phil/poll-bundle où les
  membres approuvent les candidats qu'ils veulent au scrutin ; les finalistes les plus approuvés restent, avec tous ceux
  à égalité pour la dernière place, et les autres sont éliminés dans la même écriture qui ouvre le scrutin ; son
  dépouillement est à tous une fois fermée.
- Des candidatures déposées sous un nom avec une déclaration, révisées, répondant à jusqu'à dix questions, retirées,
  disqualifiées avec un motif public ; un membre qui s'est porté candidat ne gère ni ne scrute l'élection.
- Le scrutin comme sondage de phil/poll-bundle : classé, dépouillé au vote unique transférable de Meek sur les sièges,
  anonyme avec un reçu par défaut, se fermant de lui-même, les candidats dans un ordre tiré au sort ; l'acclamation
  quand il n'y a pas plus de candidats que de sièges.
- `Ballots`, qui dépose, modifie et retire les bulletins, avec la participation ; `ElectionPages`, qui lit les
  élections, les candidatures, le bulletin, le dépouillement — pour les scrutateurs une fois le scrutin fermé, pour tous
  une fois publié — et le résultat.
- `ElectionPollPolicy`, le décorateur de la politique de phil/poll-bundle : le sondage d'une élection n'est géré que par
  l'élection.
- Le journal de chaque élection : chaque décision de ses gestionnaires, de ses scrutateurs et de son calendrier, écrite
  avec l'élection, avec sa candidature et son motif public ; les membres qui ont décidé montrés aux gestionnaires et aux
  scrutateurs seulement.
- Chaque écriture conditionnelle à la révision de l'élection lue, `ElectionChanged` sinon ; des événements PSR-14 qui ne
  portent que des identifiants.
- Le stockage Doctrine DBAL, ses trois tables ajoutées au schéma que génère l'ORM, et un stockage en mémoire ; les tests
  de contrat d'un stockage.
- `ElectionMaintenance::forget()`, qui donne au remplaçant les élections, les candidatures et les décisions d'un membre
  effacé.
- Des tests unitaires et d'intégration, une cible de fuzz des valeurs tapées, et la documentation dans `doc/` avec son
  miroir français.
- La recette Flex dans `recipe/0.1` : le bundle enregistré et `config/packages/phil_elections.yaml`, ses
  gestionnaires et ses scrutateurs en commentaire.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.

### Sécurité

- Exige `phil/poll-bundle` 0.4.3-alpha ou plus récent, sa dernière version de sécurité.

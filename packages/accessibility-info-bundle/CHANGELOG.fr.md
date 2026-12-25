<!-- phil-dev source-sha256=c319eb6255367cf07330b3f9ecc54e5ef55447b7d6e0eccfb66b9ac52c648f97 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/accessibility-info-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.0-alpha.

### Ajouté

- Quand `phil/privacy-bundle` 0.6.4 ou plus récent est installé, `AccessNeedsPrivacy` se joint aux demandes d'une
  personne : l'export des besoins d'accès qu'elle a déclarés, pour chaque lieu et chaque événement, et leur effacement.
  `AccessNeedsVault::everythingOf()` et `forget()` font de même dans une application qui ne l'a pas.

### Modifié

- **Rupture** : `AccessNeedsStore` gagne `ofParticipant()` : votre propre stockage la réalise.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.

## 0.1.0-alpha - 2026-12-22

### Ajouté

- `PhilAccessibilityInfoBundle` : phil/accessibility-info dans Symfony, configuré sous `phil_accessibility_info`.
- `InfoStore` : les renseignements de chaque lieu ou événement par sa clé (`InfoKey`), dans la table
  `phil_accessibility_info` par Doctrine DBAL, dans la forme rangée de phil/accessibility-info, ou en mémoire ; la
  table est ajoutée au schéma de sa connexion.
- La page publique, à `/accessibility-info/{key}` et `/infos-accessibilite/{key}` : les interruptions en cours ou
  annoncées d'abord, puis chaque morceau que demande CAN-ASC-5.2.1, en anglais et en français, avec sa description
  schema.org ; un plan ou une photo lié seulement depuis une adresse `https://` ou un chemin du site.
- La page des organisateurs, à `/accessibility-info/{key}/organizer`, derrière un rôle ou un voteur sur la clé : les
  manques, chacun avec son paragraphe de la norme, et les besoins déclarés comptés et mis en regard des offres
  (`OrganizerReport`, `NeedTally`) ; jamais mise en cache.
- `AccessNeeds` et `AccessNeedsVault` : les besoins qu'un participant déclare — des éléments, une personne de soutien,
  une note —, scellés par Symfony KeyManagement (`KeyManagementSealer`) et liés à la clé et au participant, dans la
  table `phil_accessibility_info_access_need` ; la construction du conteneur échoue quand aucune façon de les sceller
  n'est nommée.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.

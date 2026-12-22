<!-- phil-dev source-sha256=efca5ddd94195578f58ae97a162a51cf4a47c5b0f5e77f2818371d852ff8dc61 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/accessibility-info-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/). Jusqu'au lancement public
du paquet, scindé vers son dépôt public, ce fichier garde une seule section « Ajouté » qui décrit l'état actuel.

## NEXT - YYYY-MM-DD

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

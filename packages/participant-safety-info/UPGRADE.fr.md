<!-- phil-dev source-sha256=4909cbf06bdc7540602fe3574e1a0c7a1c68f4143d2043cfad35d0e5a792d2b5 -->
<!-- phil-dev source-sha256=0 -->
# Mise à niveau

[English](UPGRADE.md)

Ce qui change d'une version mineure de `phil/participant-safety-info` à la suivante, et ce qu'une application y fait. Le
[journal des modifications](CHANGELOG.fr.md) donne tous les changements.

## De 0.1 à 0.2

### Un magasin a quatre méthodes de plus

Une classe qui implémente `Contract\SafetyInfoStore` ajoute `keepUntil()`, `participantsKeptUntilBefore()`, `events()` et
`deleteOfEvent()`, décrites dans [Points d'extension](doc/fr/extension-points.md). Elles lisent et écrivent les colonnes
que le magasin a déjà : les enregistrements de la 0.1 restent tels quels, et aucune migration n'est nécessaire.

### Un événement reporté

Une application qui reporte un événement redemande leur accord à ses participants, avec `awaitingAgreement()` et
`renew()`. Sans leur réponse, l'information part à la date qu'ils connaissaient, comme avant. Voir
[Un événement qui change de date](doc/fr/access-rules.md#un-événement-qui-change-de-date).

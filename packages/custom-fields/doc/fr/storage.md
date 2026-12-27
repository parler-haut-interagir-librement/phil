<!-- phil-dev source-sha256=e990b8f060c037c55ac850a9115e0c38b404bb4ccf11cf99b00192aa6d687926 -->
# Stockage

## Valeurs

`Record::stored()` donne les valeurs saisies qui ne sont ni secrètes ni vides, par clé : une colonne JSON de
l'enregistrement les garde telles quelles. Les formules sont omises, puisque le validateur les recalcule quand
l'enregistrement est relu ; les secrets sont omis, puisque `Record::secrets()` les donne pour un stockage à part.

```php
$record = $validator->validate($fieldSet, $input, stored: $entity->fields + $vault->load($entity->id))->record();

$entity->fields = $record->stored();                     // JSON column
$vault->store($entity->id, $record->secrets());          // encrypted store

// Reading back:
$record = $validator->validate($fieldSet, $entity->fields + $vault->load($entity->id))->record();
```

`stored` contient les valeurs que l'enregistrement avait : un champ que [sa condition](fields.md#conditions) cache garde
la sienne. Donnez-le aussi quand un enregistrement relu est sauvegardé de nouveau.

Pour un champ filtré ou trié souvent, une colonne de base de données générée à partir de la valeur JSON et indexée
(MySQL, PostgreSQL) garde la requête rapide sans une table par champ.

## Définitions

`JsonCodec` encode un `FieldSet`, relations comprises, et une liste `Kits` en JSON versionné, pour une table de
réglages, un fichier ou une exportation entre sites :

```php
use Phil\CustomFields\JsonCodec;

$codec = new JsonCodec();
$json = $codec->encodeFieldSet($fieldSet);
$fieldSet = $codec->decodeFieldSet($json);

$json = $codec->encodeKits($kits);
$kits = $codec->decodeKits($json);
```

L'encodage écrit chaque membre de chaque champ, valeurs par défaut comprises, de sorte qu'une définition stockée se lit
de la même façon après une mise à niveau ; seuls `removedIn` et `shownWhen`, un objet avec son `field` et ses `values`,
sont omis des champs qui n'en ont pas :

```json
{"v":1,"fields":[{"key":"hours","type":"decimal","label":"Hours","required":true,"default":null,"choices":[],"min":0,"max":null,"scale":1,"formula":null,"visibility":"public","permission":null,"section":null}],"relations":[]}
```

Le décodage refuse avec `InvalidEncoding` un texte qui n'est pas du JSON, plus grand que ce que lit le codec (4 Mo par
défaut ; le constructeur accepte de 64 octets à 64 Mo), plus profond que 16 niveaux, d'une autre version, avec un
membre manquant ou inconnu, un membre d'un mauvais type, des relations imbriquées sur plus de 3 niveaux, ou une
définition que les classes refusent, dont l'`InvalidDefinition` est gardée comme exception précédente.

## Modifier une définition

Les valeurs sont gardées par clé : renommer une clé est donc une migration des valeurs stockées. Une valeur qu'une
définition modifiée refuse — un choix retiré, une borne resserrée — apparaît comme une violation quand
l'enregistrement est relu ; l'application décide s'il faut corriger la valeur ou assouplir la définition.

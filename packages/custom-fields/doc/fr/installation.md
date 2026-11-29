<!-- phil-dev source-sha256=79fb4965682a3f2df60df7a56826e38075ec7af21608da2fc508865873e0a556 -->
# Installation

```sh
composer require phil/custom-fields
```

Le paquet exige PHP 8.5 ou une version plus récente avec `ext-mbstring`, et rien d'autre.

## Un premier ensemble de champs

L'application garde ses définitions où elle veut — une table que ses administrateurs modifient, une colonne de
réglages, un fichier — et en construit un `FieldSet`, ou en décode un avec `JsonCodec`. Chaque champ est vérifié à sa
construction, et chaque formule à celle de son ensemble de champs.

```php
use Phil\CustomFields\Field;
use Phil\CustomFields\FieldSet;
use Phil\CustomFields\FieldType;

$learner = new FieldSet([
    new Field('employee_number', FieldType::Text, 'Employee number', required: true, max: 20),
    new Field('hired_on', FieldType::Date, 'Hired on', max: '2100-12-31'),
    new Field('languages', FieldType::MultiChoice, 'Languages', choices: ['en', 'fr', 'es'], min: 1),
]);
```

## Valider ce que les gens saisissent

```php
use Phil\CustomFields\Validator;

$validation = new Validator()->validate($learner, $input);

foreach ($validation->violations as $violation) {
    $form->get($violation->field)->addError($translator->trans('custom_fields.'.$violation->code->value, [
        '%limit%' => $violation->limit,
    ]));
}

if ($validation->isValid()) {
    $profile->fields = $validation->record()->stored();
}
```

Une violation porte le champ, un `ViolationCode` et, quand la valeur a franchi une limite, cette limite sous forme de
texte : l'application rédige le message dans sa propre langue. `Validator` ne garde rien entre les appels : une seule
instance sert donc toutes les requêtes d'un worker de longue durée ; il en va de même de `FieldSet`, `Kits` et
`JsonCodec`, qui sont immuables.

## Relire un enregistrement stocké

Les valeurs stockées repassent par le validateur, qui les relit et recalcule les formules :

```php
$record = new Validator()->validate($learner, $profile->fields)->record();
$record->get('hired_on');   // '2019-04-01'
```

`record()` lève `InvalidInput` quand la validation a échoué : une valeur stockée qu'une définition modifiée refuse
apparaît comme une violation, jamais comme une valeur erronée.

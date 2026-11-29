# Installation

```sh
composer require phil/custom-fields
```

The package needs PHP 8.5 or later with `ext-mbstring`, and nothing else.

## A first field set

The application keeps its definitions where it likes — a table its administrators edit, a settings column, a file —
and builds a `FieldSet` from them, or decodes one with `JsonCodec`. Every field is checked when it is built, and every
formula when its field set is.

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

## Validating what people enter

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

A violation carries the field, a `ViolationCode` and, when the value crossed a limit, that limit as text: the
application words the message in its own language. `Validator` keeps nothing between calls, so one instance serves
every request of a long-running worker; so do `FieldSet`, `Kits` and `JsonCodec`, which are immutable.

## Reading a stored record back

The stored values go back through the validator, which reads them again and computes the formulas:

```php
$record = new Validator()->validate($learner, $profile->fields)->record();
$record->get('hired_on');   // '2019-04-01'
```

`record()` throws `InvalidInput` when the validation failed: a stored value that a changed definition now refuses
shows up as a violation, never as a wrong value.

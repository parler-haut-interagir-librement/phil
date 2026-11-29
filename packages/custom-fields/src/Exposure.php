<?php

declare(strict_types=1);

namespace Phil\CustomFields;

/**
 * What one person may see and edit of a record, for one audience: the fields of a form or a page, and the values of a
 * page, a feed or an export.
 *
 * - a public field is seen by everyone;
 * - an internal field by the staff audience only;
 * - a restricted field by whoever holds its permission;
 * - a secret field by nobody: the staff audience may write it, never read it.
 *
 * A formula is never edited. An exposure is built for one request and keeps nothing else.
 */
final readonly class Exposure
{
    public function __construct(
        private PermissionCheckerInterface $permissions,
        private Audience $audience = Audience::Public,
    ) {
    }

    public function canSee(Field $field): bool
    {
        return match ($field->visibility) {
            Visibility::Public => true,
            Visibility::Internal => Audience::Staff === $this->audience,
            Visibility::Restricted => $this->permissions->isGranted((string) $field->permission),
            Visibility::Secret => false,
        };
    }

    public function canEdit(Field $field): bool
    {
        if (FieldType::Formula === $field->type) {
            return false;
        }

        return Visibility::Secret === $field->visibility ? Audience::Staff === $this->audience : $this->canSee($field);
    }

    /**
     * The fields to show, in display order.
     *
     * @return list<Field>
     */
    public function visibleFields(FieldSet $fieldSet): array
    {
        return array_values(array_filter($fieldSet->fields, $this->canSee(...)));
    }

    /**
     * The fields of an edit form, in display order.
     *
     * @return list<Field>
     */
    public function editableFields(FieldSet $fieldSet): array
    {
        return array_values(array_filter($fieldSet->fields, $this->canEdit(...)));
    }

    /**
     * The values to show, by key, in display order.
     *
     * @return array<string, int|float|string|bool|list<string>|null>
     */
    public function values(Record $record): array
    {
        $values = [];

        foreach ($this->visibleFields($record->fieldSet) as $field) {
            $values[$field->key] = $record->get($field->key);
        }

        return $values;
    }
}

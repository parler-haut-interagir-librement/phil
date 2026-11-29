# Configuration

The bundle's configuration lives under `phil_custom_fields`; every option has a default, and the bundle works without
any:

```yaml
# config/packages/phil_custom_fields.yaml
phil_custom_fields:
    schemas:
        course:
            fields: '%kernel.project_dir%/config/custom_fields/course.json'
            kits: '%kernel.project_dir%/config/custom_fields/course.kits.json'
        learner:
            fields: '%kernel.project_dir%/config/custom_fields/learner.json'
    staff_permission: ROLE_ADMIN
    max_definition_bytes: 4000000
    max_related: 10000
```

| Option | Default | What it does |
|---|---|---|
| `schemas` | none | The schemas kept in JSON files, by name: lowercase letters, digits, `_`, `-` and `.`, from a letter, 64 characters at most. See [Schemas](schemas.md). |
| `schemas.<name>.fields` | required | The JSON file of the schema's field set, in the format of `JsonCodec`. |
| `schemas.<name>.kits` | `null` | The JSON file of its kits, in the same format; a schema without kits leaves it out. |
| `staff_permission` | `ROLE_ADMIN` | The permission of the staff audience — a role, or an attribute one of your voters decides —; `null` lets every page choose its audience. See [Visibility](visibility.md). |
| `max_definition_bytes` | `4000000` | The largest JSON file of a field set or of kits read, from 64 bytes to 64 MB. |
| `max_related` | `10000` | The most records of one relation a validation reads for the aggregates of formulas, from 1 to 1,000,000. |

A schema name outside the pattern, a schema without `fields` or a bound out of its range stops the container from
building, with the option named.

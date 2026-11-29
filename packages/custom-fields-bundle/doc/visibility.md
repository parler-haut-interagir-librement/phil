# Visibility

`phil/custom-fields` decides who sees each field — public, internal, restricted to a permission, or secret — for one
audience: `Audience::Public` for members and visitors, `Audience::Staff` for the people who run the site. The bundle
gives it the person of the request.

## Permissions

`SecurityPermissions` implements `PermissionCheckerInterface` over Symfony Security: a restricted field's permission is
asked of the authorization checker, as a role or as an attribute one of your voters decides. Without SecurityBundle,
nobody holds any permission, and restricted fields are shown to nobody. Alias `PermissionCheckerInterface` to a service
of your own to decide otherwise.

## The staff audience

A page chooses its audience — the `audience` option of the form, the last argument of `custom_field_values()` —, and
the bundle grants the staff audience only to whoever holds `staff_permission`, `ROLE_ADMIN` by default. Anyone else gets
the public audience, so that a form or a template that forgot to check never shows an internal field to a member nor
lets them write a secret.

```yaml
phil_custom_fields:
    staff_permission: ROLE_COURSE_MANAGER
```

`staff_permission: null` turns the check off: every page then chooses its audience, and the application checks access to
the pages that ask for the staff one. `Exposures::audience()` gives the audience the person of the request gets, and
`Exposures::for()` the library's `Exposure` for it.

## Secrets

A secret field — an access code, a licence key — is written by the staff audience and never read back: the form shows
an empty password input, a value left empty keeps the stored one, and `custom_field_values()` never gives it. Keep
secrets apart from the other values, in an encrypted store, as [Forms](forms.md#a-submission) shows.

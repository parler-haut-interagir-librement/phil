# Templates

The bundle ships two Twig templates and their English and French messages, in the `phil_profiles` domain. It has no
route and no controller: the application renders the templates from its own controllers, and `ProfilePages` has
already left out every part the reader may not see. TwigBundle finds the templates under `@PhilProfiles`.

## The page of a profile

```php
$view = $pages->view($owner, $viewer) ?? throw $this->createNotFoundException();

return $this->render('@PhilProfiles/profile.html.twig', [
    'profile' => $view,
    'person' => $pages->personJsonLd($owner, Url::fromString($this->generateUrl('member', ['member' => $owner], UrlGeneratorInterface::ABSOLUTE_URL))),
]);
```

| Variable | What it holds |
|---|---|
| `profile` | The `ProfileView`. Required. |
| `person` | The schema.org `Person` from `ProfilePages::personJsonLd()`, null for a page a visitor does not open. |
| `layout` | A layout defining the `head`, `title` and `content` blocks; `@PhilProfiles/layout.html.twig` by default. |

The page shows the name, the pronouns, the bio with its line breaks, the fields and the links. A web address field is a
link, a text field keeps its line breaks. The owner sees who each field shows to.

A link the member's page was found to link back to is marked `rel="me"`, which Mastodon and others read as proof of the
same owner, and labelled verified; any other link is `rel="nofollow ugc"`. The template encodes `person` itself, with
`<`, `>`, `&` and the quotes escaped, so that no name or bio closes the script element.

A field's label is its name translated in the `phil_profiles_fields` domain, which the application fills; the name
itself when the domain has no such message:

```php
// translations/phil_profiles_fields.en.php
return ['hometown' => 'Home town'];
```

The `actions` block, below the pronouns, is where the application puts its links to edit the profile or to block the
member.

## The directory

```php
return $this->render('@PhilProfiles/directory.html.twig', [
    'entries' => $pages->directory($viewer, $filters, 21, $offset),
    'next_url' => $hasNext ? $this->generateUrl('members', ['page' => $page + 1]) : null,
]);
```

| Variable | What it holds |
|---|---|
| `entries` | The `DirectoryEntry` list from `ProfilePages::directory()`. Required. |
| `profile_route` | The route of a profile's page, given `member`; `phil_profiles_profile` by default. |
| `previous_url`, `next_url` | The addresses of the previous and next pages; a link for each one not null. |
| `layout` | A layout defining the `head`, `title` and `content` blocks; `@PhilProfiles/layout.html.twig` by default. |

The `filters` block, below the title, is where the application puts its form on the filterable fields.

## Messages

The application overrides a message in its own `translations/phil_profiles+intl-icu.<locale>.php`, and a template in
`templates/bundles/PhilProfilesBundle/`.

## The stylesheet

The bundle's layout has no inline style, so a strict content security policy holds. It loads
`bundles/philprofiles/profiles.css`, which `bin/console assets:install` publishes and AssetMapper serves too, and
follows the light or dark theme of the reader. A layout of the application may load the same sheet: its rules apply
inside an element of the class `phil-profiles`.

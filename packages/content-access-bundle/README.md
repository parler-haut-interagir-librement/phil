# phil/content-access-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/content-access-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/content-access-bundle)

**Decide in a Symfony application who reads each content — from the person signed in, their grants and the
application's facts — and never send the reserved part to whoever may not read it.**

phil/content-access-bundle brings phil/content-access to a Symfony application. The library decides, for a viewer at an
instant, whether a content is read in full, as a preview before its cut, as a locked entry or not at all; the bundle
gives it the **viewer of the request** — the user of Symfony Security, the roles their token reaches, a verified email
domain and the client address behind the trusted proxies — and the **grants** of the sources the application tags,
read **once per person and request** and forgotten between two requests of a worker.

A content of the application implements `ProtectedContent`, and the **providers of facts** the application tags tell a
rule what the application knows of that content and that viewer, such as a lesson completed. A content everyone reads
asks for neither: the session stays unread, and the response cacheable. The application's own **condition types** join
the generic comparisons and the four types of access in one registry.

A **voter** answers `phil_content_access.read` — the whole content — and `phil_content_access.view` — the content
appears at all. **Twig functions** give the decision, the blocks of a UJO (Universal JSON Output) document the decision
lets through, and the schema.org properties of the policy, the same for every viewer. `DecisionResponses` answers a
hidden content with the **same 404 as a missing one** and keeps a personal decision out of every cache. A **command**
checks stored policies against the registry and prints their fingerprint.

When phil/commerce-subscription-bundle is enabled, the **features of a person's subscriptions** are grants.

## Status

| Part | State |
|---|---|
| The viewer from Symfony Security, the grants cached per request, the facts and condition types tagged | Implemented and tested |
| `ContentAccess`, the voter, the Twig functions, the 404 and the cache headers | Implemented and tested |
| The command `phil:content-access:lint-policy` | Implemented and tested |
| The features of phil/commerce-subscription-bundle as grants | Implemented and tested |
| The administration of policies in pages, the private RSS feed by revocable token, the email at the end of an access | Not written |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, the bundle, Security, and a first protected page. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Usage](doc/usage.md) | The viewer, `ContentAccess`, the voter, the Twig functions, the HTTP responses and the command. |
| [Extension points](doc/extension-points.md) | Sources of grants, facts, condition types, the subscriptions, what is stable. |
| [Testing](doc/testing.md) | The tests and the application they run in. |
| [Reference](doc/reference.md) | Every public type and service, with its role. |

## Quick start

```sh
composer require phil/content-access-bundle
```

```php
use Phil\ContentAccessBundle\Infrastructure\Security\ContentAccessVoter;

#[IsGranted(ContentAccessVoter::VIEW, subject: 'episode', statusCode: 404)]
public function show(Episode $episode): Response
{
    return $this->render('episode.html.twig', ['episode' => $episode]);
}
```

```twig
{% set decision = content_access(episode) %}
{% for block in content_visible_blocks(decision, episode.document.blocks) %}
    {{ include('blocks/' ~ block.type ~ '.html.twig') }}
{% endfor %}
```

## Requirements

PHP 8.5 or later, Symfony 8.2.2 with FrameworkBundle, and phil/content-access. SecurityBundle gives the viewer signed
in, TwigBundle the functions, the Console the command; each is optional.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).

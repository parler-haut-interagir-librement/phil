# Problems

`ProblemDetailsListener` answers exceptions with RFC 9457 problem details, `application/problem+json`.

| The exception | Where | The answer |
|---|---|---|
| `ProblemException` | Anywhere | Its problem, its status, its headers |
| An HTTP exception (`NotFoundHttpException`, `AccessDeniedHttpException`…) | Under `problem_details.paths` | The blank problem of its status: `{"type": "about:blank", "status": 404, "title": "Not Found"}`, with the exception's headers |
| `OptimisticLockException` of Doctrine, thrown or wrapped up to eight levels deep — by Messenger's `HandlerFailedException`, or unwrapped by a bus with `unwrap_exceptions` | Under `problem_details.paths`, in debug too | A `409` of the stable type `urn:phil:problem:write-conflict` (`ProblemDetailsListener::WRITE_CONFLICT_TYPE`), without the entity nor its versions |
| Any other exception | Under `problem_details.paths`, out of debug | A `500` without detail; in debug, Symfony's error page |

## Requests API Platform handles

API Platform answers the errors of its own operations as problems, with members of its own — the violations of a
`422` among them. A request that carries the attribute `_api_resource_class` or `_api_operation`, which API Platform
puts on the requests it handles, is therefore left to it even under `problem_details.paths`: only a `ProblemException`
is answered there, since the application throws it on purpose. The other routes under the same paths — a controller
of the application beside the API Platform resources — keep their problems. `ApiPlatformRequests::handles()` tells
the two apart; nothing of API Platform is loaded for it.

The `phil/api-symfony` template relies on it: it covers `/api` with API Platform and lists `^/api/` under
`problem_details.paths`.

```yaml
phil_api_contract:
    problem_details:
        paths: ['^/api/']    # API Platform keeps its own errors; the application's controllers under /api get problems
```

```php
use Phil\ApiContract\Problem\ProblemDetails;
use Phil\ApiContractBundle\Infrastructure\Http\ProblemException;

throw ProblemException::of(409, 'This order was already shipped.');

throw new ProblemException(
    ProblemDetails::create(429, 'https://example.com/problems/slow-down', 'Slow down', extensions: ['limit' => 10]),
    ['Retry-After' => '60'],
);
```

## Write conflicts

An entity with a `#[ORM\Version]` column refuses a flush over a version someone else changed meanwhile, with an
`OptimisticLockException`. Under the paths, the caller gets:

```json
{"type": "urn:phil:problem:write-conflict", "status": 409, "title": "The resource changed since it was read.", "detail": "Read it again, then send the change again."}
```

A client tests the `type`, which stays the same from one version to the next, rather than the title. `ETag` and
`If-Match` are left to the routes that change a resource.

## Details

`detail` is read by the caller: never put an exception's message in it. `ProblemDetailsResponse` writes a problem
for a controller that returns one rather than throwing it.

The extension member `details`, the named details of a problem, is always written as an object, `{}` when it holds
nothing, so that a client walking its members never meets a list:

```php
return new ProblemDetailsResponse(ProblemDetails::create(422, extensions: ['details' => $errorsByField]));
// {"type": "about:blank", "status": 422, "details": {}} when $errorsByField is []
```

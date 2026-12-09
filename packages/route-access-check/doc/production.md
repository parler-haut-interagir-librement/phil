# Production review

[Français](fr/production.md)

Access rules are not all a deployment exposes. `ProductionReview` judges the application as production runs it, and
the checker writes what it finds among the configuration warnings, after those of the detectors:

| Warning | Raised when |
|---|---|
| `DEBUG` | The kernel runs in debug mode (`APP_DEBUG`): an error page shows the stack trace and the configuration. |
| `PROFILER` | The profiler is enabled: it keeps each request it collects, headers, session and queries included. |
| `PROFILER_ROUTES` | A route under `/_profiler` or `/_wdt` is loaded, even though the profiler is off. |
| `API_DOCUMENTATION` | A route under one of `API_DOCUMENTATION_PATHS` is loaded: `/api/doc`, `/api/docs`, `/swagger`, `/openapi`, `/redoc`, `/graphiql`, `/api/graphql/graphiql`. |
| `TRUSTED_PROXIES` | `framework.trusted_proxies` holds a range of every address, such as `0.0.0.0/0` or `::/0`: any client forges its `X-Forwarded-For`. |
| `SOURCE_MAPS` | The public directory serves `.map` files; the warning names the first five, sorted, and counts the others. |
| `SOURCE_MAP_SCAN_STOPPED` | The search went past `MAX_SCANNED_ENTRIES` entries (100,000) and stopped. |
| `UNREADABLE_PUBLIC_DIRECTORY` | The public directory cannot be listed. |

The last rule of `access_control` is the [default deny](access-rules.md#the-default-deny) of `SecurityConfigDetector`.

```php
use Phil\RouteAccessCheck\Production\ProductionReview;
use Phil\RouteAccessCheck\Production\ProductionSettings;

$review = new ProductionReview(new ProductionSettings(
    debug: false,
    profiler: false,
    trustedProxies: ['10.0.0.1'],
    publicDirectory: __DIR__.'/public',
));

$report = new RouteAccessChecker($detectors, reviews: [$review])->check($routes);
```

A prefix matches a path up to a `/`, a `.` or a placeholder, case aside: `/api/doc` names `/api/doc.json` and
`/api/doc/{area}`, not `/api/document`. The second argument replaces the list of documentation paths. A documentation
route is reported even when protected: load it in dev only, or remove its path from the list once protected.

Symbolic links of the public directory are not followed. `REMOTE_ADDR` and private ranges in `trusted_proxies` are not
reported: they are right when the application is reached only through its proxy.

Run the review in the production environment only: in dev, the debug mode and the profiler are expected. The bundle
does it in the environments of `production.environments`.

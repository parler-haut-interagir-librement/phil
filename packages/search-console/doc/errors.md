# Errors and limits

Every exception of the package implements `SearchConsoleException`: one `catch` takes them all.

| Exception | When | Worth trying again |
|---|---|---|
| `InvalidQuery` | A property, a range, a filter, a query or an address refused before any request | No: the call is wrong |
| `InvalidCredentials` | A service account key or an OAuth client refused before any request | No |
| `TokenRefused` | Google's token endpoint refused the grant; `error` holds the OAuth code, `isGrantRevoked()` says whether consent is gone | Not while the grant is revoked |
| `RequestFailed` | Google answered an error: `status`, `googleStatus`, `reason`, Google's message cut to 300 characters, `retryAfter` | `isRetryable()`: a `429` or a `5xx`, after `retryAfter` seconds when given |
| `Unreachable` | Google did not answer within the limits, or the network failed | Yes, later |
| `UnreadableAnswer` | Google's answer is no JSON, longer than the limits, or a field is missing or of the wrong type | Only if Google changed its answer by mistake |

`RequestFailed::isUnauthorized()` is a `401`: the token was refused, and `GoogleTokens::forget()` asks for another at
the next request. `isForbidden()` is a `403`: the account may not read the property, or the property is not one of its
own. Google's status and reason are kept only when they have the shape Google gives them, capitals and underscores, and
its message only stripped of control characters.

## Limits

Every request goes through phil/safe-http, to Google's own hosts, with no redirect followed.

| Request | Silence | Whole request | Answer |
|---|---|---|---|
| Search Console (`SearchConsoleClient::limits()`) | 30 s | 60 s | 16 MiB, a page of 25,000 rows with room to spare |
| Token (`GoogleTokens::limits()`) | 10 s | 20 s | 64 KiB |

An answer cut at its limit is refused, never read in part. Each field of an answer is read with its type: a count is a
number or digits, never negative; an instant is RFC 3339; a list is a list.

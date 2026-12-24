# Sending

## The endpoint of a target

`EndpointDiscovery::discover()` reads the target through `phil/safe-http`, its redirects followed, and finds its
endpoint in the order the recommendation gives:

1. the first `Link` header with `rel="webmention"`, the relation compared without case among the others of the link;
2. else the first `link` or `a` element of the page with that relation, in document order, the page read only when it
   is HTML or XHTML, and when its tree would not take too much memory or time.

The endpoint is resolved against the address that answered, after the redirects; an empty one is that address. It is
kept only when it is a public `http` or `https` address. The `Endpoint` says where it was found — `DiscoveredBy`
`LinkHeader`, `LinkElement` or `AnchorElement` —, so that a failed sending can be explained.

## The sending

`Sender::send($source, $target)` discovers the endpoint, then posts `source` and `target`, form-encoded, to it. A
`POST` follows no redirect. The `SendResult` gives the target, the endpoint, the status and the outcome:

| `SendOutcome` | When |
|---|---|
| `Accepted` | The endpoint answered `2xx` |
| `NoEndpoint` | The target names none, does not answer `2xx`, or names one that is not public |
| `Refused` | The endpoint answered another status |
| `Failed` | The endpoint did not answer, or answered with a redirect |

## The targets of a content

`Sender::sendFor($source, $html, $previousHtml = '')` reads the `a` and `area` links of the content, resolved against
the source, and sends to each public target of another host than the source's, once by address without its fragment,
`max_targets` at most; a content whose tree would take too much memory or time names none:

- **Publication**: the content alone.
- **Update**: the content and its previous version, so that a page the new version no longer links to is told, and its
  receiver removes the mention.
- **Deletion**: the page answers `410`, and the application sends for its last content, so that every receiver removes
  its mention.

`Sender::targets()` gives the same targets without sending, for an application that sends them from a queue, one
message by target.

The sending reads and posts to other sites: run it from a worker, after the page is published, rather than during the
request that publishes it.

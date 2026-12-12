# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `PressDesk` | The valid desk of an event: policy, requests, badges and coverage; its decisions, views and purge. |
| `AccreditationRequest` | A person's request and its audit trail; the decisions its status allows. |
| `Step` | One change of a request: its status, when, which reviewer, why. |
| `AccreditationPolicy` | What the desk accredits and asks: roles, proofs, last day, places. |
| `Coverage` | A piece an accredited outlet published about the event. |
| `Role` | What an accredited person does at the event. |
| `Medium` | Where the coverage appears. |
| `Status` | Where a request stands. |
| `Reason` | Why a request is refused or an accreditation withdrawn. |
| `View\Badge` | What a badge and the list at the door show of an accredited person. |
| `Format\PressDeskJson` | The stored form of a desk, as JSON or as an array. |
| `Exception\PressAccreditationException` | Every exception the library throws. |
| `Exception\InvalidAccreditation` | A desk, a request, a part of them or a stored form that breaks a rule, with the place and the reason. |
| `Exception\RefusedTransition` | A decision the state of a request does not allow. |
| `Exception\UnknownApplicant` | A decision that names a person without a request. |

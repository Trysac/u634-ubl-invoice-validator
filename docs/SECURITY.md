# Security

Threat model: invoices are untrusted XML.

Defended:
- XXE and entity expansion: any `DOCTYPE` is refused before parsing (`XML-DOCTYPE`); the parser also runs with `LIBXML_NONET`.
- Resource exhaustion: input above `maxBytes` (default 5000000) is refused; at most 20 parse problems and 100 schema problems are reported.
- Arithmetic: decimals are exact scaled integers with a 9-digit limit and overflow detection; no public method accepts a float.
- Messages never contain more than 200 characters of input.

Not defended:
- Libxml's depth and size limits beyond `maxBytes` are not configured by this library.
- Extra rules supplied by the caller run with the caller's own trust; a rule that throws is reported as `RULE-ERROR`.
- Passing the rules is not a legal or signature check.

Report vulnerabilities as described in the root `SECURITY.md`.

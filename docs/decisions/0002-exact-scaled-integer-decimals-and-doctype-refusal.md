# Exact scaled-integer decimals and DOCTYPE refusal

Status: accepted (generated, pending human review)

## Context

Invoice checks compare money values, and floats cannot represent 0.1 + 0.2 exactly. Invoices are also untrusted XML that may carry entity declarations pointing at local files.

## Decision

Money is held in an immutable Decimal class that stores a scaled integer, accepts only strings, allows at most 9 digits and detects overflow. Totals are compared with a tolerance of 0.01. Any DOCTYPE is refused with rule XML-DOCTYPE before libxml parses the text, and the parser runs with LIBXML_NONET and without entity substitution. Problems are sorted by source line so they come in document order.

## Consequences

Results are exact and deterministic, and no external entity can be read. Numbers longer than 9 digits are reported as NUMBER-FORMAT and overflows as NUMBER-RANGE. Valid documents that legitimately use a DOCTYPE are refused, which is acceptable for UBL.

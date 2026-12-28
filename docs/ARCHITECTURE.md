# Architecture

`Validator` is the entry point. `validate()` runs these steps and never throws on bad input:

1. size limit (`maxBytes`, default 5000000) gives `INPUT-SIZE`;
2. a `DOCTYPE` is refused with `XML-DOCTYPE` before parsing, so no entity is ever read;
3. parsing with libxml (`LIBXML_NONET`, internal errors) gives `XML-PARSE` with the line;
4. the root must be a UBL 2.1 `Invoice`;
5. the optional `SchemaSet` adds `XSD` problems;
6. `BuiltInRules` checks required elements, currencies, line amounts, taxes and totals; extra `Rule` objects run after it;
7. problems are sorted by source line (stable), so they come in document order.

`Decimal` stores numbers as scaled integers (at most 9 digits, overflow is detected); no public method takes a float. `Problem`, `ValidationResult` and `SchemaSet` are immutable. All errors derive from `UblException`, which has a stable `errorCode()`.

The small XSD used by the tests is written to a temporary directory at test time.

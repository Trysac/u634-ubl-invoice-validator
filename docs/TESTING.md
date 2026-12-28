# Testing

## Running

```sh
php vendor/bin/phpunit   # PHPUnit tests, property tests included
php scripts/check.php    # every gate, as CI and the factory run it
```

## Test files

- `tests/ValidatorTest.php`: validation of the fixtures in `tests/fixtures/ubl` (`simple.xml`, `two-taxes.xml`, `allowance.xml`) and of mutated copies: payable mismatch, line amount, tax sum, tax calculation with tolerance, missing identifier, currency mix and tax currency.
- `tests/DecimalTest.php`: exact arithmetic, percent, rounding half away from zero, tolerance, rejected text and overflow.
- `tests/SchemaSetTest.php`: the XSD route with small schemas written to a temporary directory; schema discovery, broken schema, and blank or missing directories.
- `tests/TextPropertiesTest.php`: seeded property tests of decimal arithmetic against integer cents, and of the text excerpt limit.
- `tests/TextTest.php`: the text excerpt helper and exception messages and codes.
- `tests/ConformanceTest.php`: the official OASIS UBL 2.1 examples against the official schema, in the `conformance` group; it is skipped when the files are not present.

## Policy

- Tests exercise the public API and assert returned values, thrown exceptions and their messages.
- Tests are deterministic: no network; the seeded property tests produce the same cases on every run.

## Layout

Tests live in `tests/` in the namespace `Trysac\UblInvoiceValidator\Tests`. Fixtures go in `tests/fixtures/`, read with `__DIR__ . '/fixtures/...'`.

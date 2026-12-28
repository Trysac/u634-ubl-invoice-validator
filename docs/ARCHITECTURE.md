# Architecture

## Purpose

`trysac/u634-ubl-invoice-validator` is a small, dependency-free PHP library: Validates UBL 2.1 invoices in PHP: structure, arithmetic of lines, taxes and totals, with a path and a rule code for each problem

## Shape

```text
caller code --> namespace Trysac\UblInvoiceValidator (src/, PSR-4)
                    |
                    +-- final classes with static, pure functions; no I/O, no global mutable state
                    +-- @internal helpers (optional)
```

- **Public API**: every public class, method, constant and property under `src/` that is not
  marked `@internal`. Internal helpers may change without a major version.
- **Errors**: invalid input throws an `\InvalidArgumentException` subclass of the library (such as
  `BlankInputException`) documented with `@throws`. The library never echoes, exits or changes
  global state (ini settings, error handlers, the locale).
- **Side effects**: none. If a feature needs I/O, accept a stream resource, a string or a small
  interface instead of opening resources, and record the choice in an ADR.

## Quality contract

`scripts/check.php` is the single definition of the gates; `fabrica.json` tells the factory and CI
how to run it. See [TESTING.md](TESTING.md).

## Decisions

Architecture decisions are recorded in [decisions/](decisions/) as numbered ADRs.

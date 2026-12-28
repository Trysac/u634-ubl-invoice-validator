# ubl-invoice-validator

[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)
[![CI](https://github.com/Trysac/u634-ubl-invoice-validator/actions/workflows/ci.yml/badge.svg)](https://github.com/Trysac/u634-ubl-invoice-validator/actions/workflows/ci.yml)

Validates UBL 2.1 invoices in PHP: structure, arithmetic of lines, taxes and totals, with a path and a rule code for each problem

## Problem

Describe in two or three sentences the concrete problem this utility solves, who hits it, and what
they do today without it. Replace this paragraph when the first real feature lands.

## Install

```sh
composer require trysac/u634-ubl-invoice-validator
```

Until it is published on Packagist, add this repository as a VCS repository in your
`composer.json` and require a release tag. Requires PHP 8.4 or newer. No dependencies outside the
PHP standard library.

## Usage

```php
<?php

declare(strict_types=1);

use Trysac\UblInvoiceValidator\Text;

// normalize() trims surrounding whitespace and lower-cases the text.
$name = Text::normalize('  Hello World '); // 'hello world'

// Blank input is rejected explicitly instead of returning an empty string.
Text::normalize('   '); // throws BlankInputException ('input is blank')
```

## Documentation

- [Architecture](docs/ARCHITECTURE.md) and [decisions](docs/decisions/)
- [Testing](docs/TESTING.md) and [security](docs/SECURITY.md)
- [Project record](docs/PROJECT.md) and [stack](docs/STACK.md)
- [Changelog](CHANGELOG.md) and [contributing guide](CONTRIBUTING.md)

## How to verify

Run `make ci` from the repository root. It runs the same gate as the factory and CI, and it must pass before a pull request.

## License

[MIT](LICENSE) (c) 2026 Miguel Gomez

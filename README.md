# ubl-invoice-validator

Validates UBL 2.1 invoices in PHP: structure first, then the arithmetic of lines, taxes and totals. Every problem carries a rule code, the XPath-like path of the element, the expected value and the actual value.

A schema accepts an invoice whose total does not match its lines. This library says which element is wrong, which value was expected and which rule was broken.

## Install

The package is not published. Install it from the repository:

```
composer config repositories.ubl vcs https://github.com/Trysac/u634-ubl-invoice-validator
composer require trysac/u634-ubl-invoice-validator:dev-main
```

## Usage

```php
<?php
use Trysac\UblInvoiceValidator\Validator;
require 'vendor/autoload.php';
$result = (new Validator())->validate((string) file_get_contents('tests/fixtures/ubl/simple.xml'));
echo $result->isValid() ? "valid\n" : "invalid\n";
foreach ($result->problems as $p) {
    echo $p->rule, ' ', $p->path, ' expected ', $p->expected, ' actual ', $p->actual, "\n";
}
```

## API

- `Validator::validate(string $xml): ValidationResult` never throws on bad input; it reports problems.
- `Validator::__construct(int $maxBytes = 5000000, ?SchemaSet $schemas = null, array $rules = [])` throws `UblException` when `maxBytes` is below 1.
- `Validator::withRule(Rule $rule): Validator` and `Validator::withSchemas(SchemaSet $schemas): Validator` return a new validator.
- `ValidationResult` exposes `problems` (document order), `isValid()`, `count()`, `rules()` and `forRule(string $rule)`.
- `Problem` exposes `rule`, `message`, `path`, `expected`, `actual`, `line` and `identifier`; messages are at most 200 characters.
- `Rule` is an interface with `code()` and `check(\DOMDocument $document): array`.
- `SchemaSet::fromDirectory(string $directory)` finds `UBL-Invoice-2.1.xsd` at any depth, or else the first `.xsd` at top level. It throws `BlankInputException` for a blank directory and `UblException` when the directory or schema is missing.
- `UblException::errorCode()` returns a stable code such as `INVALID-DECIMAL`, `INVALID-LIMIT`, `SCHEMA-LOAD` or `DECIMAL-OVERFLOW`.

### Extra rules

`Validator::withRule()` returns a new validator; the rule below is executed by the test suite.

```php
<?php
use Trysac\UblInvoiceValidator\BuiltInRules;
use Trysac\UblInvoiceValidator\Problem;
use Trysac\UblInvoiceValidator\Rule;

final class NoteRequired implements Rule
{
    public function code(): string
    {
        return 'NOTE-REQUIRED';
    }

    public function check(DOMDocument $document): array
    {
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('cbc', BuiltInRules::NS_CBC);
        $notes = $xpath->query('/*/cbc:Note');
        if (false === $notes || 0 === $notes->length) {
            return [new Problem('NOTE-REQUIRED', 'a cbc:Note is required', '/Invoice/cbc:Note')];
        }

        return [];
    }
}

$validator = (new Validator())->withRule(new NoteRequired());
```

### XSD

`SchemaSet::fromDirectory($dir)` with `Validator::withSchemas()` adds libxml schema errors with rule `XSD` and the libxml line.

## Rules covered

`XML-PARSE`, `XML-DOCTYPE`, `INPUT-SIZE`, `ROOT-ELEMENT`, `REQUIRED`, `NUMBER-FORMAT`, `NUMBER-RANGE`, `CURRENCY-MIX`, `LINE-AMOUNT` (quantity times price, plus line charges, minus line allowances), `TAX-CALC` (base times rate, tolerance 0.01), `TAX-SUM`, `TOTAL-LINES`, `TOTAL-TAXEXCL`, `TOTAL-TAXINCL`, `TOTAL-PAYABLE`, `XSD`, plus the rules you add.

Passing these rules is not a legal validation: country profiles, digital signatures, credit notes and correcting documents are not checked. Prices with a `BaseQuantity` other than 1 are not checked for `LINE-AMOUNT`. Numbers have at most 9 digits.

## How to verify

```
composer install
php scripts/check.php
php vendor/bin/phpunit
bash ci/conformance-setup.sh && php vendor/bin/phpunit --group conformance
```

The conformance group validates the official OASIS UBL 2.1 examples against the official schema; it is skipped when the files are not present.

## Security

See [docs/SECURITY.md](docs/SECURITY.md).

## License

MIT

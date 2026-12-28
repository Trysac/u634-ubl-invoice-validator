<?php

declare(strict_types=1);

namespace Trysac\UblInvoiceValidator\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Trysac\UblInvoiceValidator\BuiltInRules;
use Trysac\UblInvoiceValidator\Decimal;
use Trysac\UblInvoiceValidator\Problem;
use Trysac\UblInvoiceValidator\Rule;
use Trysac\UblInvoiceValidator\SchemaSet;
use Trysac\UblInvoiceValidator\UblException;
use Trysac\UblInvoiceValidator\ValidationResult;
use Trysac\UblInvoiceValidator\Validator;

/**
 * Tests of the validator against the shared fixtures.
 *
 * @internal
 */
final class ValidatorTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function validFixtures(): iterable
    {
        yield 'simple' => ['simple.xml'];

        yield 'two taxes' => ['two-taxes.xml'];

        yield 'allowance' => ['allowance.xml'];
    }

    #[DataProvider('validFixtures')]
    public function testFixturesAreValid(string $name): void
    {
        $result = new Validator()->validate(self::fixture($name));
        self::assertTrue($result->isValid());
        self::assertCount(0, $result->problems);
        self::assertCount(0, $result);
    }

    public function testPayableAmountMismatch(): void
    {
        $xml = self::replaceNth(self::fixture('simple.xml'), '<cbc:PayableAmount currencyID="EUR">118.00</cbc:PayableAmount>', '<cbc:PayableAmount currencyID="EUR">119.00</cbc:PayableAmount>');
        $result = new Validator()->validate($xml);
        self::assertCount(1, $result->problems);
        $problem = $result->problems[0];
        self::assertSame('TOTAL-PAYABLE', $problem->rule);
        self::assertSame('/Invoice/cac:LegalMonetaryTotal/cbc:PayableAmount', $problem->path);
        self::assertSame('118.00', $problem->expected);
        self::assertSame('119.00', $problem->actual);
        self::assertGreaterThan(0, $problem->line);
    }

    public function testLineAmountMismatchCarriesTheLineIdentifier(): void
    {
        $xml = self::replaceNth(self::fixture('simple.xml'), '<cbc:LineExtensionAmount currencyID="EUR">100.00</cbc:LineExtensionAmount>', '<cbc:LineExtensionAmount currencyID="EUR">90.00</cbc:LineExtensionAmount>', 2);
        $problems = new Validator()->validate($xml)->forRule('LINE-AMOUNT');
        self::assertCount(1, $problems);
        self::assertSame('1', $problems[0]->identifier);
        self::assertSame('100.00', $problems[0]->expected);
        self::assertSame('90.00', $problems[0]->actual);
        self::assertSame('/Invoice/cac:InvoiceLine/cbc:LineExtensionAmount', $problems[0]->path);
    }

    public function testTaxSumMismatch(): void
    {
        $xml = self::replaceNth(self::fixture('simple.xml'), '<cbc:TaxAmount currencyID="EUR">18.00</cbc:TaxAmount>', '<cbc:TaxAmount currencyID="EUR">19.00</cbc:TaxAmount>');
        $problems = new Validator()->validate($xml)->forRule('TAX-SUM');
        self::assertCount(1, $problems);
        self::assertSame('18.00', $problems[0]->expected);
        self::assertSame('19.00', $problems[0]->actual);
    }

    public function testTaxCalcMismatchAndTolerance(): void
    {
        $bad = self::replaceNth(self::fixture('simple.xml'), '<cbc:TaxAmount currencyID="EUR">18.00</cbc:TaxAmount>', '<cbc:TaxAmount currencyID="EUR">17.00</cbc:TaxAmount>', 2);
        $problems = new Validator()->validate($bad)->forRule('TAX-CALC');
        self::assertCount(1, $problems);
        self::assertSame('18.00', $problems[0]->expected);
        self::assertSame('17.00', $problems[0]->actual);

        $within = self::replaceNth(self::fixture('simple.xml'), '<cbc:TaxAmount currencyID="EUR">18.00</cbc:TaxAmount>', '<cbc:TaxAmount currencyID="EUR">18.01</cbc:TaxAmount>', 2);
        self::assertSame([], new Validator()->validate($within)->forRule('TAX-CALC'));
    }

    public function testMissingIdentifierIsRequired(): void
    {
        $xml = str_replace('<cbc:ID>INV-001</cbc:ID>', '', self::fixture('simple.xml'));
        $result = new Validator()->validate($xml);
        self::assertCount(1, $result->problems);
        self::assertSame('REQUIRED', $result->problems[0]->rule);
        self::assertSame('/Invoice/cbc:ID', $result->problems[0]->path);
    }

    public function testMixedCurrency(): void
    {
        $xml = str_replace('currencyID="EUR">118.00', 'currencyID="USD">118.00', self::fixture('simple.xml'));
        $problems = new Validator()->validate($xml)->forRule('CURRENCY-MIX');
        self::assertNotSame([], $problems);
        self::assertSame('EUR', $problems[0]->expected);
        self::assertSame('USD', $problems[0]->actual);
    }

    public function testTaxCurrencyTotalIsAllowed(): void
    {
        $xml = str_replace('<cbc:DocumentCurrencyCode>EUR</cbc:DocumentCurrencyCode>', '<cbc:DocumentCurrencyCode>EUR</cbc:DocumentCurrencyCode><cbc:TaxCurrencyCode>USD</cbc:TaxCurrencyCode>', self::fixture('simple.xml'));
        $xml = str_replace('<cac:LegalMonetaryTotal>', '<cac:TaxTotal><cbc:TaxAmount currencyID="USD">19.50</cbc:TaxAmount></cac:TaxTotal><cac:LegalMonetaryTotal>', $xml);
        self::assertTrue(new Validator()->validate($xml)->isValid());
    }

    #[TestDox('all problems are returned in document order')]
    public function testAllProblemsAreReturnedInDocumentOrder(): void
    {
        $xml = self::fixture('simple.xml');
        $xml = str_replace('<cbc:ID>INV-001</cbc:ID>', '', $xml);
        $xml = str_replace('<cbc:Percent>18</cbc:Percent>', '<cbc:Percent>19</cbc:Percent>', $xml);
        $xml = self::replaceNth($xml, 'currencyID="EUR">118.00', 'currencyID="USD">118.00');
        $xml = str_replace('<cbc:PriceAmount currencyID="EUR">50.00', '<cbc:PriceAmount currencyID="EUR">60.00', $xml);
        $result = new Validator()->validate($xml);
        self::assertCount(4, $result->problems);
        self::assertSame(['REQUIRED', 'TAX-CALC', 'CURRENCY-MIX', 'LINE-AMOUNT'], $result->rules());
    }

    public function testInvalidNumberAndMissingParts(): void
    {
        $xml = str_replace('<cbc:PriceAmount currencyID="EUR">50.00', '<cbc:PriceAmount currencyID="EUR">abc', self::fixture('simple.xml'));
        $problems = new Validator()->validate($xml)->forRule('NUMBER-FORMAT');
        self::assertCount(1, $problems);
        self::assertSame('abc', $problems[0]->actual);

        $noLines = (string) preg_replace('#<cac:InvoiceLine>.*</cac:InvoiceLine>#s', '', self::fixture('simple.xml'));
        $rules = new Validator()->validate($noLines)->forRule('REQUIRED');
        self::assertSame('/Invoice/cac:InvoiceLine', self::first($rules)->path);

        $noTotals = (string) preg_replace('#<cac:LegalMonetaryTotal>.*</cac:LegalMonetaryTotal>#s', '', self::fixture('simple.xml'));
        self::assertSame('/Invoice/cac:LegalMonetaryTotal', self::first(new Validator()->validate($noTotals)->forRule('REQUIRED'))->path);

        $noAmount = str_replace('<cbc:LineExtensionAmount currencyID="EUR">100.00</cbc:LineExtensionAmount>', '', self::fixture('simple.xml'));
        self::assertNotSame([], new Validator()->validate($noAmount)->forRule('REQUIRED'));

        $noPayable = str_replace('<cbc:PayableAmount currencyID="EUR">118.00</cbc:PayableAmount>', '', self::fixture('simple.xml'));
        self::assertSame('/Invoice/cac:LegalMonetaryTotal/cbc:PayableAmount', self::first(new Validator()->validate($noPayable)->forRule('REQUIRED'))->path);
    }

    public function testNumberOutOfRange(): void
    {
        $xml = str_replace('<cbc:InvoicedQuantity unitCode="C62">2', '<cbc:InvoicedQuantity unitCode="C62">999999999', self::fixture('simple.xml'));
        $xml = str_replace('<cbc:PriceAmount currencyID="EUR">50.00', '<cbc:PriceAmount currencyID="EUR">999999999', $xml);
        self::assertNotSame([], new Validator()->validate($xml)->forRule('NUMBER-RANGE'));
    }

    public function testLineChargeAndBaseQuantity(): void
    {
        $charge = str_replace('<cac:Price>', '<cac:AllowanceCharge><cbc:ChargeIndicator>true</cbc:ChargeIndicator><cbc:Amount currencyID="EUR">5.00</cbc:Amount></cac:AllowanceCharge><cac:Price>', self::fixture('simple.xml'));
        self::assertNotSame([], new Validator()->validate($charge)->forRule('LINE-AMOUNT'));
        $unknown = str_replace('<cac:Price>', '<cac:AllowanceCharge><cbc:ChargeIndicator>maybe</cbc:ChargeIndicator><cbc:Amount currencyID="EUR">5.00</cbc:Amount></cac:AllowanceCharge><cac:Price>', self::fixture('simple.xml'));
        self::assertSame([], new Validator()->validate($unknown)->forRule('LINE-AMOUNT'));
        $base = str_replace('<cbc:PriceAmount currencyID="EUR">50.00</cbc:PriceAmount>', '<cbc:PriceAmount currencyID="EUR">500.00</cbc:PriceAmount><cbc:BaseQuantity>10</cbc:BaseQuantity>', self::fixture('simple.xml'));
        self::assertSame([], new Validator()->validate($base)->forRule('LINE-AMOUNT'));
    }

    public function testTwoLinesHaveIndexedPaths(): void
    {
        $xml = str_replace('<cbc:InvoicedQuantity unitCode="C62">3', '<cbc:InvoicedQuantity unitCode="C62">4', self::fixture('two-taxes.xml'));
        $problems = new Validator()->validate($xml)->forRule('LINE-AMOUNT');
        self::assertSame('/Invoice/cac:InvoiceLine[2]/cbc:LineExtensionAmount', self::first($problems)->path);
        self::assertSame('2', self::first($problems)->identifier);
    }

    public function testWrongRoot(): void
    {
        self::assertSame(['ROOT-ELEMENT'], new Validator()->validate('<Foo/>')->rules());
    }

    public function testDecimalApiTakesNoFloat(): void
    {
        foreach ([Decimal::class, Validator::class, ValidationResult::class, Problem::class, SchemaSet::class] as $class) {
            foreach (new \ReflectionClass($class)->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
                foreach ($method->getParameters() as $parameter) {
                    self::assertStringNotContainsString('float', (string) $parameter->getType());
                }
            }
        }
    }

    public function testDoctypeIsRefusedAndExternalEntityIsNeverRead(): void
    {
        $file = sys_get_temp_dir() . '/ubl-validator-secret-' . getmypid() . '.txt';
        file_put_contents($file, 'local-secret');

        try {
            $xml = '<?xml version="1.0"?><!DOCTYPE Invoice [<!ENTITY xxe SYSTEM "file://' . $file . '">]><Invoice xmlns="' . BuiltInRules::NS_INVOICE . '">&xxe;</Invoice>';
            $result = new Validator()->validate($xml);
            self::assertSame(['XML-DOCTYPE'], $result->rules());
            self::assertStringNotContainsString('local-secret', (string) json_encode($result->problems));
            self::assertSame(['XML-DOCTYPE'], new Validator()->validate(strtolower($xml))->rules());
        } finally {
            unlink($file);
        }
    }

    public function testInputSize(): void
    {
        $params = new \ReflectionClass(Validator::class)->getConstructor()?->getParameters() ?? [];
        $names = array_map(static fn(\ReflectionParameter $p): string => $p->getName(), $params);
        self::assertContains('maxBytes', $names);
        $default = array_values($params)[0] ?? throw new \LogicException('no parameter');
        self::assertSame($default->getDefaultValue(), Validator::DEFAULT_MAX_BYTES);
        self::assertSame(['INPUT-SIZE'], new Validator(10)->validate(str_repeat('a', 11))->rules());
        self::assertSame(['INPUT-SIZE'], new Validator()->validate(str_repeat('a', 5000001))->rules());
    }

    public function testInvalidLimitIsRejected(): void
    {
        $this->expectException(UblException::class);
        new Validator(0);
    }

    public function testMalformedXmlGivesParseProblemWithLine(): void
    {
        $result = new Validator()->validate('<Invoice>' . "\n" . '<a></Invoice>');
        $problems = $result->forRule('XML-PARSE');
        self::assertNotSame([], $problems);
        self::assertGreaterThanOrEqual(1, $problems[0]->line);
        self::assertSame(['XML-PARSE'], new Validator()->validate('   ')->rules());
    }

    public function testWithRuleReturnsANewValidator(): void
    {
        $base = new Validator();
        $extended = $base->withRule(new NoteRequired());
        self::assertNotSame($base, $extended);
        self::assertTrue($base->validate(self::fixture('simple.xml'))->isValid());
        $result = $extended->validate(self::fixture('simple.xml'));
        self::assertSame(['NOTE-REQUIRED'], $result->rules());
        self::assertSame('/Invoice/cbc:Note', self::first($result->problems)->path);
        $withNote = str_replace('<cbc:InvoiceTypeCode>380', '<cbc:Note>Thanks</cbc:Note><cbc:InvoiceTypeCode>380', self::fixture('simple.xml'));
        self::assertTrue($extended->validate($withNote)->isValid());
    }

    public function testReadmeShowsTheNoteRule(): void
    {
        $readme = file_get_contents(dirname(__DIR__) . '/README.md');
        self::assertIsString($readme);
        self::assertStringContainsString('NOTE-REQUIRED', $readme);
        self::assertStringContainsString('class NoteRequired implements Rule', $readme);
    }

    public function testFailingRuleBecomesAProblem(): void
    {
        $failing = new class implements Rule {
            public function code(): string
            {
                return 'BOOM';
            }

            public function check(\DOMDocument $document): array
            {
                throw new \RuntimeException('secret detail');
            }
        };
        $result = new Validator()->withRule($failing)->validate(self::fixture('simple.xml'));
        self::assertSame(['RULE-ERROR'], $result->rules());
        self::assertStringNotContainsString('secret detail', self::first($result->problems)->message);
    }

    public function testAcceptanceLiterals(): void
    {
        $content = file_get_contents('tests/fixtures/ubl/simple.xml');
        self::assertIsString($content);
        self::assertTrue(new Validator()->validate($content)->isValid());
        $url = 'https://docs.oasis-open.org/ubl/os-UBL-2.1/UBL-2.1.zip';
        $sha = '60b80d76394a8a2add90723ecb8e0e2e9d826775de9749df37a72d60703f86ed';
        $script = file_get_contents(dirname(__DIR__) . '/ci/conformance-setup.sh');
        self::assertIsString($script);
        self::assertStringContainsString($url, $script);
        self::assertStringContainsString($sha, $script);
        self::assertStringContainsString('sha256sum -c', $script);
        self::assertTrue(new Validator(5000000)->validate($content)->isValid());
    }

    /**
     * @param list<Problem> $list
     */
    private static function first(array $list): Problem
    {
        self::assertNotSame([], $list);

        return $list[0] ?? throw new \LogicException('empty');
    }

    private static function fixture(string $name): string
    {
        $content = file_get_contents(__DIR__ . '/fixtures/ubl/' . $name);
        self::assertIsString($content);

        return $content;
    }

    private static function replaceNth(string $xml, string $search, string $replace, int $n = 1): string
    {
        $position = 0;
        for ($i = 0; $i < $n; ++$i) {
            $found = strpos($xml, $search, 0 === $i ? 0 : $position + 1);
            self::assertNotFalse($found);
            $position = $found;
        }

        return substr_replace($xml, $replace, $position, strlen($search));
    }
}

/**
 * Extra rule shown in the README.
 *
 * @internal
 */
final class NoteRequired implements Rule
{
    public function code(): string
    {
        return 'NOTE-REQUIRED';
    }

    public function check(\DOMDocument $document): array
    {
        $xpath = new \DOMXPath($document);
        $xpath->registerNamespace('cbc', BuiltInRules::NS_CBC);
        $notes = $xpath->query('/*/cbc:Note');
        if (false === $notes || 0 === $notes->length) {
            return [new Problem('NOTE-REQUIRED', 'a cbc:Note is required', '/Invoice/cbc:Note')];
        }

        return [];
    }
}

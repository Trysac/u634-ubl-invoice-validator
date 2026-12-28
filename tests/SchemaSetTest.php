<?php

declare(strict_types=1);

namespace Trysac\UblInvoiceValidator\Tests;

use PHPUnit\Framework\TestCase;
use Trysac\UblInvoiceValidator\BlankInputException;
use Trysac\UblInvoiceValidator\BuiltInRules;
use Trysac\UblInvoiceValidator\SchemaSet;
use Trysac\UblInvoiceValidator\UblException;
use Trysac\UblInvoiceValidator\Validator;

/**
 * Tests of the XSD route.
 *
 * @internal
 */
final class SchemaSetTest extends TestCase
{
    /** @var list<string> */
    private array $dirs = [];

    protected function tearDown(): void
    {
        foreach ($this->dirs as $dir) {
            if (!is_dir($dir)) {
                continue;
            }
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($iterator as $info) {
                if ($info instanceof \SplFileInfo) {
                    $info->isDir() ? rmdir($info->getPathname()) : unlink($info->getPathname());
                }
            }
            rmdir($dir);
        }
        $this->dirs = [];
    }

    public function testSchemaErrorsAppearWithRuleXsdAndLine(): void
    {
        $dir = $this->makeDir('small', ['invoice.xsd' => self::smallSchema()]);
        $validator = new Validator()->withSchemas(SchemaSet::fromDirectory($dir));
        $xml = file_get_contents(__DIR__ . '/fixtures/ubl/simple.xml');
        self::assertIsString($xml);
        $result = $validator->validate($xml);
        $xsd = $result->forRule('XSD');
        self::assertNotSame([], $xsd);
        self::assertGreaterThan(0, $xsd[0]->line);
    }

    public function testDocumentAcceptedBySchemaHasNoXsdProblem(): void
    {
        $dir = $this->makeDir('ok', ['invoice.xsd' => self::smallSchema()]);
        $validator = new Validator()->withSchemas(SchemaSet::fromDirectory($dir));
        $xml = '<Invoice xmlns="' . BuiltInRules::NS_INVOICE . '" xmlns:cbc="' . BuiltInRules::NS_CBC . '"><cbc:ID>1</cbc:ID></Invoice>';
        self::assertSame([], $validator->validate($xml)->forRule('XSD'));
    }

    public function testMainSchemaIsPreferredAtAnyDepth(): void
    {
        $dir = $this->makeDir('deep', ['a.xsd' => '<x/>', 'maindoc/UBL-Invoice-2.1.xsd' => self::smallSchema()]);
        self::assertStringEndsWith('UBL-Invoice-2.1.xsd', SchemaSet::fromDirectory($dir)->schemaFile);
    }

    public function testBrokenSchemaGivesXsdProblem(): void
    {
        $dir = $this->makeDir('bad', ['bad.xsd' => '<not-a-schema/>']);
        $validator = new Validator()->withSchemas(SchemaSet::fromDirectory($dir));
        $xml = '<Invoice xmlns="' . BuiltInRules::NS_INVOICE . '"/>';
        self::assertNotSame([], $validator->validate($xml)->forRule('XSD'));
    }

    public function testEmptyDirectoryIsRejected(): void
    {
        $dir = $this->makeDir('empty', []);
        $this->expectException(UblException::class);
        SchemaSet::fromDirectory($dir);
    }

    public function testMissingDirectoryIsRejected(): void
    {
        $this->expectException(UblException::class);
        SchemaSet::fromDirectory('/nonexistent/ubl-schema-dir');
    }

    public function testBlankDirectoryIsRejected(): void
    {
        $this->expectException(BlankInputException::class);
        SchemaSet::fromDirectory('  ');
    }

    /**
     * @param array<string, string> $files
     */
    private function makeDir(string $name, array $files): string
    {
        $dir = sys_get_temp_dir() . '/ubl-validator-test-' . getmypid() . '-' . $name;
        mkdir($dir, 0o700, true);
        $this->dirs[] = $dir;
        foreach ($files as $file => $content) {
            $path = $dir . '/' . $file;
            if (!is_dir(dirname($path))) {
                mkdir(dirname($path), 0o700, true);
            }
            file_put_contents($path, $content);
        }

        return $dir;
    }

    private static function smallSchema(): string
    {
        return '<xs:schema xmlns:xs="http://www.w3.org/2001/XMLSchema" targetNamespace="' . BuiltInRules::NS_INVOICE . '" elementFormDefault="qualified">'
            . '<xs:element name="Invoice"><xs:complexType><xs:sequence>'
            . '<xs:any namespace="' . BuiltInRules::NS_CBC . '" processContents="skip" minOccurs="0" maxOccurs="unbounded"/>'
            . '</xs:sequence></xs:complexType></xs:element></xs:schema>';
    }
}

<?php

declare(strict_types=1);

namespace Trysac\UblInvoiceValidator\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Trysac\UblInvoiceValidator\SchemaSet;
use Trysac\UblInvoiceValidator\Validator;

/**
 * Validates the official OASIS UBL 2.1 examples against the official schema (CI only).
 *
 * @internal
 */
#[Group('conformance')]
final class ConformanceTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function examples(): iterable
    {
        yield 'full example' => ['UBL-Invoice-2.1-Example.xml'];

        yield 'trivial example' => ['UBL-Invoice-2.1-Example-Trivial.xml'];
    }

    #[DataProvider('examples')]
    public function testOfficialExampleHasNoSchemaProblem(string $name): void
    {
        $dir = getenv('UBL_OFFICIAL_DIR');
        if (!is_string($dir) || '' === $dir) {
            $dir = dirname(__DIR__) . '/build/ubl-official';
        }
        $xml = self::find($dir, $name);
        $xsd = self::find($dir, 'UBL-Invoice-2.1.xsd');
        if (null === $xml || null === $xsd) {
            self::markTestSkipped('official UBL 2.1 files not present; run ci/conformance-setup.sh');
        }
        $content = file_get_contents($xml);
        self::assertIsString($content);
        $result = new Validator()->withSchemas(SchemaSet::fromDirectory($dir))->validate($content);
        self::assertSame([], $result->forRule('XSD'));
    }

    private static function find(string $dir, string $name): ?string
    {
        if (!is_dir($dir)) {
            return null;
        }
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $info) {
            if ($info instanceof \SplFileInfo && $info->isFile() && $info->getFilename() === $name) {
                return $info->getPathname();
            }
        }

        return null;
    }
}

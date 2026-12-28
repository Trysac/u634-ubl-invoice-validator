<?php

declare(strict_types=1);

namespace Trysac\UblInvoiceValidator\Tests;

use PHPUnit\Framework\TestCase;
use Trysac\UblInvoiceValidator\BlankInputException;
use Trysac\UblInvoiceValidator\Text;
use Trysac\UblInvoiceValidator\UblException;

/**
 * Tests of the text helper and the exceptions.
 *
 * @internal
 */
final class TextTest extends TestCase
{
    public function testShortTextIsUnchanged(): void
    {
        self::assertSame('abc', Text::excerpt('abc'));
    }

    public function testLongTextIsCutAt200Bytes(): void
    {
        self::assertSame(200, strlen(Text::excerpt(str_repeat('a', 500))));
    }

    public function testMultibyteTextIsNotSplit(): void
    {
        $cut = Text::excerpt(str_repeat('é', 150));
        self::assertLessThanOrEqual(200, strlen($cut));
        self::assertSame(1, preg_match('//u', $cut));
    }

    public function testBlankInputExceptionKeepsMessageAndCause(): void
    {
        $cause = new \RuntimeException('cause');
        $error = new BlankInputException('custom', $cause);
        self::assertSame('custom', $error->getMessage());
        self::assertSame($cause, $error->getPrevious());
        self::assertSame('BLANK-INPUT', $error->errorCode());
        self::assertSame('input is blank', new BlankInputException()->getMessage());
    }

    public function testExceptionMessageIsTruncated(): void
    {
        $error = new UblException('X', str_repeat('a', 500));
        self::assertSame(200, strlen($error->getMessage()));
        self::assertSame('X', $error->errorCode());
    }
}

<?php

declare(strict_types=1);

namespace Trysac\UblInvoiceValidator;

/**
 * An XSD schema used to validate documents with libxml.
 */
final readonly class SchemaSet
{
    /** Path of the main schema file. */
    public string $schemaFile;

    private function __construct(string $schemaFile)
    {
        $this->schemaFile = $schemaFile;
    }

    /**
     * Finds the main schema in a directory: UBL-Invoice-2.1.xsd at any depth, else the first .xsd at top level.
     *
     * @param string $directory directory holding the schema files
     *
     * @throws BlankInputException when the directory is blank
     * @throws UblException when the directory or the schema is missing
     */
    public static function fromDirectory(string $directory): self
    {
        if ('' === trim($directory)) {
            throw new BlankInputException('schema directory is blank');
        }
        if (!is_dir($directory)) {
            throw new UblException('SCHEMA-LOAD', 'schema directory not found: ' . Text::excerpt($directory, 100));
        }
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $info) {
            if ($info instanceof \SplFileInfo && $info->isFile() && 'xsd' === strtolower($info->getExtension())) {
                $files[] = $info->getPathname();
            }
        }
        sort($files);
        foreach ($files as $file) {
            if ('UBL-Invoice-2.1.xsd' === basename($file)) {
                return new self($file);
            }
        }
        $top = glob(rtrim($directory, '/') . '/*.xsd');
        if (false !== $top && [] !== $top) {
            sort($top);

            return new self($top[0]);
        }

        throw new UblException('SCHEMA-LOAD', 'no .xsd file found in the schema directory');
    }

    /**
     * Validates a document and returns one XSD problem per libxml error.
     *
     * @return list<Problem>
     */
    public function validate(\DOMDocument $document): array
    {
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        $problems = [];

        try {
            set_error_handler(static fn(): bool => true);

            try {
                $valid = $document->schemaValidate($this->schemaFile);
            } finally {
                restore_error_handler();
            }
            if (!$valid) {
                foreach (libxml_get_errors() as $error) {
                    if (count($problems) >= 100) {
                        break;
                    }
                    $problems[] = new Problem('XSD', trim($error->message), '/', null, null, max(1, $error->line));
                }
                if ([] === $problems) {
                    $problems[] = new Problem('XSD', 'schema validation failed', '/', null, null, 1);
                }
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        return $problems;
    }
}

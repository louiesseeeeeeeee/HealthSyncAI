<?php

namespace App\Services;

use DOMDocument;
use DOMElement;
use DOMXPath;
use InvalidArgumentException;
use RuntimeException;
use ZipArchive;

class StudentIdentityImportParser
{
    private const MAX_ROWS = 500;

    private const MAX_XML_BYTES = 5_000_000;

    public function parse(string $path, string $extension): array
    {
        return $this->parseForIdentityType($path, $extension, 'student');
    }

    /**
     * @return list<array<string, int|string>>
     */
    public function parseEmployees(string $path, string $extension): array
    {
        return $this->parseForIdentityType($path, $extension, 'employee');
    }

    /**
     * @return list<array<string, int|string>>
     */
    private function parseForIdentityType(string $path, string $extension, string $identityType): array
    {
        return match (strtolower($extension)) {
            'csv', 'txt' => $this->parseCsv($path, $identityType),
            'xlsx' => $this->parseXlsx($path, $identityType),
            default => throw new InvalidArgumentException('Upload a CSV, TXT, or XLSX file.'),
        };
    }

    /**
     * @return list<array<string, int|string>>
     */
    private function parseCsv(string $path, string $identityType): array
    {
        $file = fopen($path, 'rb');

        if ($file === false) {
            throw new RuntimeException('The uploaded file could not be read.');
        }

        try {
            $headers = fgetcsv($file);

            if ($headers === false) {
                throw new InvalidArgumentException('The file is empty or has no header row.');
            }

            $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $headers[0]) ?? (string) $headers[0];
            $columns = $this->mapHeaders($headers, $identityType);
            $rows = [];
            $rowNumber = 1;

            while (($values = fgetcsv($file)) !== false) {
                $rowNumber++;

                if ($rowNumber > self::MAX_ROWS + 1) {
                    throw new InvalidArgumentException('The file may contain at most 500 identity rows.');
                }

                $row = $this->mapValues($columns, $values, $rowNumber, $identityType);

                if ($this->hasValues($row)) {
                    $rows[] = $row;
                }
            }

            return $rows;
        } finally {
            fclose($file);
        }
    }

    /**
     * @return list<array<string, int|string>>
     */
    private function parseXlsx(string $path, string $identityType): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new InvalidArgumentException('XLSX import requires the PHP ZIP extension. Upload a CSV file instead.');
        }

        $archive = new ZipArchive;

        if ($archive->open($path) !== true) {
            throw new InvalidArgumentException('The XLSX workbook could not be opened.');
        }

        try {
            $workbookXml = $this->readArchiveXml($archive, 'xl/workbook.xml');
            $relationshipsXml = $this->readArchiveXml($archive, 'xl/_rels/workbook.xml.rels');
            $workbook = $this->loadXml($workbookXml);
            $relationships = $this->loadXml($relationshipsXml);
            $workbookXPath = new DOMXPath($workbook);
            $firstSheet = $workbookXPath->query('//*[local-name()="sheets"]/*[local-name()="sheet"]')->item(0);

            if (! $firstSheet instanceof DOMElement) {
                throw new InvalidArgumentException('The workbook does not contain a worksheet.');
            }

            $relationshipId = $firstSheet->getAttribute('r:id');
            $relationshipXPath = new DOMXPath($relationships);
            $target = null;

            foreach ($relationshipXPath->query('//*[local-name()="Relationship"]') as $relationship) {
                if ($relationship instanceof DOMElement && $relationship->getAttribute('Id') === $relationshipId) {
                    if ($relationship->getAttribute('TargetMode') === 'External') {
                        throw new InvalidArgumentException('External workbook links are not supported.');
                    }

                    $target = $relationship->getAttribute('Target');
                    break;
                }
            }

            if (! is_string($target) || $target === '' || str_contains($target, '..')) {
                throw new InvalidArgumentException('The workbook worksheet reference is invalid.');
            }

            $sheetPath = str_starts_with($target, '/')
                ? ltrim($target, '/')
                : 'xl/'.ltrim($target, '/');

            if (! preg_match('#^xl/worksheets/[^/]+\.xml$#', $sheetPath)) {
                throw new InvalidArgumentException('The workbook worksheet reference is unsupported.');
            }

            $sheetXml = $this->readArchiveXml($archive, $sheetPath);
            $sheet = $this->loadXml($sheetXml);
            $sharedStrings = [];
            $sharedStringsXml = $archive->statName('xl/sharedStrings.xml') === false
                ? false
                : $this->readArchiveXml($archive, 'xl/sharedStrings.xml');

            if ($sharedStringsXml !== false) {
                $sharedStrings = $this->sharedStrings($this->loadXml($sharedStringsXml));
            }

            $xpath = new DOMXPath($sheet);
            $rows = $xpath->query('//*[local-name()="sheetData"]/*[local-name()="row"]');
            $headers = null;
            $columns = [];
            $parsedRows = [];

            foreach ($rows as $rowElement) {
                if (! $rowElement instanceof DOMElement) {
                    continue;
                }

                $values = $this->xlsxRow($rowElement, $sharedStrings);

                if ($headers === null) {
                    if (! $this->hasValues($values)) {
                        continue;
                    }

                    $headers = $values;
                    $columns = $this->mapHeaders($headers, $identityType);

                    continue;
                }

                $rowNumber = (int) $rowElement->getAttribute('r');

                if ($rowNumber > self::MAX_ROWS + 1) {
                    throw new InvalidArgumentException('The workbook may contain at most 500 identity rows.');
                }

                $row = $this->mapValues($columns, $values, $rowNumber, $identityType);

                if ($this->hasValues($row)) {
                    $parsedRows[] = $row;
                }
            }

            if ($headers === null) {
                throw new InvalidArgumentException('The workbook is empty or has no header row.');
            }

            return $parsedRows;
        } finally {
            $archive->close();
        }
    }

    /**
     * @param  list<string>  $headers
     * @return array<int, string>
     */
    private function mapHeaders(array $headers, string $identityType): array
    {
        $aliases = [
            'school_id' => ['school_id', 'schoolid', 'student_id', 'student_number', 'student_no'],
            'employee_id' => ['employee_id', 'employeeid', 'employee_number', 'employee_no'],
            'first_name' => ['first_name', 'firstname', 'given_name'],
            'middle_name' => ['middle_name', 'middlename', 'middle_initial'],
            'last_name' => ['last_name', 'lastname', 'surname', 'family_name'],
            'date_of_birth' => ['date_of_birth', 'dateofbirth', 'dob', 'birth_date'],
            'program' => ['program', 'course', 'program_course'],
            'year_level' => ['year_level', 'yearlevel', 'year', 'level'],
            'section' => ['section', 'class_section'],
            'department' => ['department', 'unit'],
            'position' => ['position', 'job_title', 'title'],
        ];
        $columns = [];

        foreach ($headers as $index => $header) {
            $normalized = strtolower(trim((string) $header));
            $normalized = preg_replace('/[^a-z0-9]+/', '_', $normalized) ?? '';
            $normalized = trim($normalized, '_');

            foreach ($aliases as $field => $fieldAliases) {
                if (in_array($normalized, $fieldAliases, true)) {
                    $columns[$index] = $field;
                    break;
                }
            }
        }

        $requiredHeaders = $identityType === 'student'
            ? ['school_id', 'first_name', 'last_name', 'date_of_birth']
            : ['employee_id', 'first_name', 'last_name'];

        if (array_diff($requiredHeaders, $columns) !== []) {
            $expected = $identityType === 'student'
                ? 'Student Number, First Name, Last Name, and Date of Birth'
                : 'Employee Number, First Name, and Last Name';

            throw new InvalidArgumentException("Required headers are {$expected}.");
        }

        return $columns;
    }

    /**
     * @param  array<int, string>  $columns
     * @param  array<int, mixed>  $values
     * @return array<string, int|string>
     */
    private function mapValues(array $columns, array $values, int $rowNumber, string $identityType): array
    {
        $row = $identityType === 'student'
            ? [
                'row_number' => $rowNumber,
                'school_id' => '',
                'first_name' => '',
                'middle_name' => '',
                'last_name' => '',
                'date_of_birth' => '',
                'program' => '',
                'year_level' => '',
                'section' => '',
            ]
            : [
                'row_number' => $rowNumber,
                'employee_id' => '',
                'first_name' => '',
                'middle_name' => '',
                'last_name' => '',
                'date_of_birth' => '',
                'department' => '',
                'position' => '',
            ];

        foreach ($columns as $index => $field) {
            $value = trim((string) ($values[$index] ?? ''));

            if (in_array($field, ['school_id', 'employee_id'], true)) {
                $value = strtoupper($value);
            }

            if ($field === 'date_of_birth' && is_numeric($value)) {
                $value = $this->excelDate($value);
            }

            $row[$field] = $value;
        }

        return $row;
    }

    /**
     * @param  array<string, int|string>  $row
     */
    private function hasValues(array $row): bool
    {
        foreach ($row as $value) {
            if (is_string($value) && trim($value) !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $sharedStrings
     * @return array<int, string>
     */
    private function xlsxRow(DOMElement $row, array $sharedStrings): array
    {
        $values = [];
        $xpath = new DOMXPath($row->ownerDocument);

        foreach ($xpath->query('./*[local-name()="c"]', $row) as $cell) {
            if (! $cell instanceof DOMElement) {
                continue;
            }

            $reference = $cell->getAttribute('r');

            if (! preg_match('/^([A-Z]+)/i', $reference, $matches)) {
                continue;
            }

            $columnIndex = $this->columnIndex(strtoupper($matches[1]));
            $type = $cell->getAttribute('t');

            if ($type === 'inlineStr') {
                $values[$columnIndex] = $this->nodeText($xpath->query('./*[local-name()="is"]//*[local-name()="t"]', $cell));

                continue;
            }

            $value = $this->nodeText($xpath->query('./*[local-name()="v"]', $cell));

            if ($type === 's') {
                $values[$columnIndex] = $sharedStrings[(int) $value] ?? '';
            } else {
                $values[$columnIndex] = $value;
            }
        }

        return $values;
    }

    private function nodeText(\DOMNodeList $nodes): string
    {
        $value = '';

        foreach ($nodes as $node) {
            $value .= $node->textContent;
        }

        return $value;
    }

    private function columnIndex(string $letters): int
    {
        $index = 0;

        foreach (str_split($letters) as $letter) {
            $index = $index * 26 + ord($letter) - ord('A') + 1;
        }

        return $index - 1;
    }

    private function excelDate(string $serial): string
    {
        $days = (int) floor((float) $serial);

        if ($days < 1 || $days > 100_000) {
            return $serial;
        }

        return (new \DateTimeImmutable('1899-12-30'))
            ->modify("+{$days} days")
            ->format('Y-m-d');
    }

    private function readArchiveXml(ZipArchive $archive, string $name): string
    {
        $stat = $archive->statName($name);

        if ($stat === false) {
            throw new InvalidArgumentException('The XLSX workbook is missing a required worksheet file.');
        }

        if (($stat['size'] ?? 0) > self::MAX_XML_BYTES) {
            throw new InvalidArgumentException('The workbook contains an XML file that exceeds the import limit.');
        }

        $xml = $archive->getFromName($name);

        if ($xml === false) {
            throw new InvalidArgumentException('The XLSX workbook is missing a required worksheet file.');
        }

        return $this->checkXmlSize($xml);
    }

    private function checkXmlSize(string $xml): string
    {
        if (strlen($xml) > self::MAX_XML_BYTES) {
            throw new InvalidArgumentException('The workbook contains an XML file that exceeds the import limit.');
        }

        return $xml;
    }

    private function loadXml(string $xml): DOMDocument
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);

        try {
            if (! $document->loadXML($xml, LIBXML_NONET | LIBXML_NOBLANKS)) {
                throw new InvalidArgumentException('The workbook XML is invalid.');
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        return $document;
    }

    /**
     * @return list<string>
     */
    private function sharedStrings(DOMDocument $document): array
    {
        $strings = [];
        $xpath = new DOMXPath($document);

        foreach ($xpath->query('//*[local-name()="si"]') as $item) {
            $strings[] = $this->nodeText($xpath->query('.//*[local-name()="t"]', $item));
        }

        return $strings;
    }
}

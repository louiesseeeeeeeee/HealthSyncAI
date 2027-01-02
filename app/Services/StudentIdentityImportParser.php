<?php

namespace App\Services;

use DOMDocument;
use DOMElement;
use DOMXPath;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use ZipArchive;

class StudentIdentityImportParser
{
    private const MAX_ROWS = 500;

    private const MAX_XML_BYTES = 5_000_000;

    /**
     */
    public function parse(string $path, string $extension, ?GeminiService $gemini = null): array
    {
        $ext = strtolower($extension);

        return match ($ext) {
            'csv', 'txt', 'tsv' => $this->parseCsv($path, $gemini),
            'xlsx' => $this->parseXlsx($path, $gemini),
            default => throw new InvalidArgumentException('Upload a CSV, TSV, TXT, or XLSX file.'),
        };
    }

    private function parseCsv(string $path, ?GeminiService $gemini): array
    {
        $rawContent = @file_get_contents($path);
        if ($rawContent === false || trim($rawContent) === '') {
            throw new InvalidArgumentException('The uploaded file is empty.');
        }

        $rawContent = preg_replace('/^\xEF\xBB\xBF/', '', $rawContent) ?? $rawContent;
        $rawContent = str_replace(["\r\n", "\r"], "\n", $rawContent);
        $firstLine = strtok($rawContent, "\n") ?: '';
        $delimiter = ',';
        if (substr_count($firstLine, "\t") > substr_count($firstLine, ',')) {
            $delimiter = "\t";
        } elseif (substr_count($firstLine, ';') > substr_count($firstLine, ',')) {
            $delimiter = ';';
        }

        $file = fopen('php://temp', 'r+b');
        if ($file !== false) {
            fwrite($file, $rawContent);
            rewind($file);
        }
        if ($file === false) {
            throw new RuntimeException('The uploaded file could not be read.');
        }

        try {
            $rawRows = [];
            while (($values = fgetcsv($file, 0, $delimiter)) !== false) {
                if ($values === [null] || count($values) === 0) {
                    continue;
                }
                $values[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) ($values[0] ?? '')) ?? (string) ($values[0] ?? '');
                if ($this->hasValues($values)) {
                    $rawRows[] = $values;
                }
                if (count($rawRows) > self::MAX_ROWS + 1) {
                    throw new InvalidArgumentException('The file may contain at most 500 student rows.');
                }
            }

            if ($rawRows === []) {
                throw new InvalidArgumentException('The file contains no readable rows.');
            }

            return $this->normalizeTableRows($rawRows, $rawContent, $gemini);
        } finally {
            fclose($file);
        }
    }

    private function parseXlsx(string $path, ?GeminiService $gemini): array
    {
        if (! class_exists(ZipArchive::class)) {
            return $this->parseXlsxPurePhp($path, $gemini);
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
            $relationshipsXPath = new DOMXPath($relationships);
            $target = null;

            foreach ($relationshipsXPath->query('//*[local-name()="Relationship"]') as $relationship) {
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
                : 'xl/' . ltrim($target, '/');

            if (! preg_match('#^xl/worksheets/[^/]+\.xml$#', $sheetPath)) {
                throw new InvalidArgumentException('The workbook worksheet reference is unsupported.');
            }

            $sheetXml = $this->readArchiveXml($archive, $sheetPath);
            $sheet = $this->loadXml($sheetXml);
            $sharedStringsXml = $archive->locateName('xl/sharedStrings.xml') === false
                ? false
                : $this->readArchiveXml($archive, 'xl/sharedStrings.xml');

            $sharedStrings = [];
            if ($sharedStringsXml !== false) {
                $sharedStrings = $this->sharedStrings($this->loadXml($sharedStringsXml));
            }

            $xpath = new DOMXPath($sheet);
            $rows = $xpath->query('//*[local-name()="sheetData"]/*[local-name()="row"]');
            $rawRows = [];

            foreach ($rows as $rowElement) {
                if (! $rowElement instanceof DOMElement) {
                    continue;
                }

                $values = $this->xlsxRow($rowElement, $sharedStrings);
                if (! $this->hasValues($values)) {
                    continue;
                }

                $rawRows[] = array_values($values);
                if (count($rawRows) > self::MAX_ROWS + 1) {
                    throw new InvalidArgumentException('The workbook may contain at most 500 student rows.');
                }
            }

            if ($rawRows === []) {
                throw new InvalidArgumentException('The workbook is empty.');
            }

            $textPreview = implode("\n", array_map(
                static fn (array $r): string => implode("\t", array_map(static fn ($v) => (string) $v, $r)),
                array_slice($rawRows, 0, 200)
            ));

            return $this->normalizeTableRows($rawRows, $textPreview, $gemini);
        } finally {
            $archive->close();
        }
    }

    private function normalizeTableRows(array $rawRows, string $rawText, ?GeminiService $gemini): array
    {
        $headerRowIndex = null;
        $columns = null;
        foreach (array_slice($rawRows, 0, 5, true) as $idx => $candidateRow) {
            $mapped = $this->tryMapHeaders($candidateRow);
            if ($mapped !== null) {
                $headerRowIndex = $idx;
                $columns = $mapped;
                break;
            }
        }

        if ($columns !== null && $headerRowIndex !== null) {
            $parsed = [];
            foreach (array_slice($rawRows, $headerRowIndex + 1, null, true) as $idx => $values) {
                $row = $this->mapValues($columns, $values, $idx + 1);
                if ($this->hasValues($row)) {
                    $parsed[] = $row;
                }
            }

            if ($parsed !== []) {
                return $parsed;
            }
        }

        if ($gemini !== null) {
            $aiParsed = $this->parseWithAi($rawText, $gemini);
            if ($aiParsed !== []) {
                return $aiParsed;
            }
        }

        return $this->parseHeuristically($rawRows);
    }

    private function parseWithAi(string $rawText, GeminiService $gemini): array
    {
        try {
            $systemInstruction = 'You are a school registrar student-roster parser. Extract all student records from the uploaded file regardless of column order, missing headers, delimiter, or combined full names (e.g. "Juan Dela Cruz" or "Dela Cruz, Juan Miguel"). Return ONLY a valid JSON array where each object has keys: school_id (string, uppercase), first_name (string), middle_name (string), last_name (string), date_of_birth (string in YYYY-MM-DD format or empty string), program (string, e.g. "BSIT", "BSN", or empty string), year_level (string, e.g. "1st Year", "Grade 11", or empty string). Do not wrap in markdown fences.';

            $clipped = mb_substr($rawText, 0, 18000);
            $response = $gemini->ask(
                "Parse these student identity records into JSON:\n\n" . $clipped,
                $systemInstruction
            );

            $cleaned = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', trim($response)) ?? trim($response);
            $decoded = json_decode($cleaned, true);

            if (! is_array($decoded)) {
                return [];
            }

            $results = [];
            $rowNum = 1;
            foreach ($decoded as $item) {
                if (! is_array($item)) {
                    continue;
                }

                $schoolId = strtoupper(trim((string) ($item['school_id'] ?? '')));
                $firstName = trim((string) ($item['first_name'] ?? ''));
                $middleName = trim((string) ($item['middle_name'] ?? ''));
                $lastName = trim((string) ($item['last_name'] ?? ''));
                $fullName = trim((string) ($item['full_name'] ?? $item['name'] ?? ''));

                if ($fullName !== '' && ($firstName === '' || $lastName === '')) {
                    $split = $this->splitFullName($fullName);
                    $firstName = $firstName !== '' ? $firstName : $split['first_name'];
                    $middleName = $middleName !== '' ? $middleName : $split['middle_name'];
                    $lastName = $lastName !== '' ? $lastName : $split['last_name'];
                }

                if ($schoolId === '' && $firstName === '' && $lastName === '') {
                    continue;
                }

                $dob = trim((string) ($item['date_of_birth'] ?? ''));
                if ($dob !== '' && is_numeric($dob)) {
                    $dob = $this->excelDate($dob);
                } elseif ($dob !== '' && strtotime($dob) !== false) {
                    $dob = date('Y-m-d', strtotime($dob));
                }

                $results[] = [
                    'row_number' => $rowNum++,
                    'school_id' => $schoolId,
                    'first_name' => $firstName,
                    'middle_name' => $middleName,
                    'last_name' => $lastName,
                    'date_of_birth' => $dob,
                    'program' => trim((string) ($item['program'] ?? '')),
                    'year_level' => trim((string) ($item['year_level'] ?? '')),
                ];
            }

            return $results;
        } catch (Throwable) {
            return [];
        }
    }

    private function parseHeuristically(array $rawRows): array
    {
        $results = [];

        foreach ($rawRows as $index => $values) {
            $cells = array_values(array_filter(
                array_map(static fn ($v): string => trim((string) $v), $values),
                static fn (string $v): bool => $v !== ''
            ));

            if ($cells === []) {
                continue;
            }

            if ($index === 0) {
                $joined = strtolower(implode(' ', $cells));
                if (str_contains($joined, 'student') || str_contains($joined, 'name') || str_contains($joined, 'id')) {
                    continue;
                }
            }

            $schoolId = '';
            $dob = '';
            $program = '';
            $yearLevel = '';
            $nameCandidates = [];

            foreach ($cells as $cell) {
                if ($schoolId === '' && preg_match('/^[A-Za-z0-9-]{4,24}$/', $cell) && preg_match('/\d/', $cell) && ! preg_match('/^\d{4}[-/]\d{1,2}[-/]\d{1,2}$/', $cell) && ! preg_match('/^\d{1,2}[-/]\d{1,2}[-/]\d{2,4}$/', $cell)) {
                    $schoolId = strtoupper($cell);
                } elseif ($dob === '' && (preg_match('/^\d{4}[-/]\d{1,2}[-/]\d{1,2}$/', $cell) || preg_match('/^\d{1,2}[-/]\d{1,2}[-/]\d{2,4}$/', $cell)) && strtotime($cell) !== false) {
                    $dob = date('Y-m-d', strtotime($cell));
                } elseif ($yearLevel === '' && preg_match('/^(?:[1-6]\s*(?:st|nd|rd|th)?\s*(?:yr|year)?|grade\s*\d{1,2}|g\d{1,2})$/i', $cell)) {
                    $yearLevel = $cell;
                } elseif ($program === '' && preg_match('/^(?:Bachelor\s+of\b|BS\b|BA\b|AB\b|BSED\b|BEED\b|STEM\b|ABM\b|HUMSS\b|GAS\b|TVL\b|ICT\b).{0,140}$/i', $cell)) {
                    $program = trim($cell);
                } else {
                    $nameCandidates[] = $cell;
                }
            }

            $firstName = '';
            $middleName = '';
            $lastName = '';

            if (count($nameCandidates) === 1) {
                $split = $this->splitFullName($nameCandidates[0]);
                $firstName = $split['first_name'];
                $middleName = $split['middle_name'];
                $lastName = $split['last_name'];
            } elseif (count($nameCandidates) === 2) {
                $firstName = $nameCandidates[0];
                $lastName = $nameCandidates[1];
            } elseif (count($nameCandidates) >= 3) {
                $firstName = $nameCandidates[0];
                $middleName = $nameCandidates[1];
                $lastName = $nameCandidates[2];
            }

            if ($schoolId === '' && $firstName === '' && $lastName === '') {
                continue;
            }

            $results[] = [
                'row_number' => $index + 1,
                'school_id' => $schoolId,
                'first_name' => $firstName,
                'middle_name' => $middleName,
                'last_name' => $lastName,
                'date_of_birth' => $dob,
                'program' => $program,
                'year_level' => $yearLevel,
            ];
        }

        return $results;
    }

    private function tryMapHeaders(array $headers): ?array
    {
        $aliases = [
            'school_id' => ['student_id', 'studentid', 'student_number', 'student_no', 'student_id_no', 'school_id', 'schoolid', 'id_number', 'id_no', 'lrn', 'id'],
            'full_name' => ['student_name', 'studentname', 'full_name', 'fullname', 'name_of_student', 'complete_name', 'name'],
            'first_name' => ['first_name', 'firstname', 'given_name', 'fname'],
            'middle_name' => ['middle_name', 'middlename', 'middle_initial', 'mname', 'mi'],
            'last_name' => ['last_name', 'lastname', 'surname', 'family_name', 'lname'],
            'date_of_birth' => ['date_of_birth', 'dateofbirth', 'dob', 'birth_date', 'birthdate', 'birthday'],
            'program' => ['college_program', 'program', 'course', 'program_course', 'degree_program', 'strand'],
            'year_level' => ['year_level', 'yearlevel', 'year', 'level', 'yr_level', 'grade_level'],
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

        $hasId = in_array('school_id', $columns, true);
        $hasSplitName = in_array('first_name', $columns, true) && in_array('last_name', $columns, true);
        $hasFullName = in_array('full_name', $columns, true);

        if (! $hasId || (! $hasSplitName && ! $hasFullName)) {
            return null;
        }

        return $columns;
    }

    private function mapValues(array $columns, array $values, int $rowNumber): array
    {
        $row = [
            'row_number' => $rowNumber,
            'school_id' => '',
            'first_name' => '',
            'middle_name' => '',
            'last_name' => '',
            'date_of_birth' => '',
            'program' => '',
            'year_level' => '',
        ];

        $rawFullName = '';

        foreach ($columns as $index => $field) {
            $value = trim((string) ($values[$index] ?? ''));

            if ($field === 'school_id') {
                $value = strtoupper($value);
            }

            if ($field === 'date_of_birth' && is_numeric($value)) {
                $value = $this->excelDate($value);
            }

            if ($field === 'full_name') {
                $rawFullName = $value;
                continue;
            }

            $row[$field] = $value;
        }

        if ($rawFullName !== '' && ($row['first_name'] === '' || $row['last_name'] === '')) {
            $parsed = $this->splitFullName($rawFullName);
            if ($row['last_name'] === '') {
                $row['last_name'] = $parsed['last_name'];
            }
            if ($row['first_name'] === '') {
                $row['first_name'] = $parsed['first_name'];
            }
            if ($row['middle_name'] === '') {
                $row['middle_name'] = $parsed['middle_name'];
            }
        }

        if ($row['middle_name'] === '' && $row['first_name'] !== '') {
            $ext = $this->extractMiddleFromFirstName($row['first_name']);
            $row['first_name'] = $ext['first_name'];
            $row['middle_name'] = $ext['middle_name'];
        }

        if ($row['year_level'] !== '') {
            $row['year_level'] = $this->normalizeYearLevel($row['year_level']);
        }

        return $row;
    }

    private function hasValues(array $row): bool
    {
        foreach ($row as $key => $value) {
            if ($key === 'row_number') {
                continue;
            }
            if (is_scalar($value) && trim((string) $value) !== '') {
                return true;
            }
        }

        return false;
    }

    private function xlsxRow(DOMElement $row, array $sharedStrings): array
    {
        $values = [];
        $xpath = new DOMXPath($row->ownerDocument);

        foreach ($xpath->query('./*[local-name()="c"]', $row) as $cell) {
            if (! $cell instanceof DOMElement) {
                continue;
            }

            $reference = $cell->getAttribute('r');
            if (! preg_match('/^([A-Z]+)\d+$/', $reference, $matches)) {
                continue;
            }

            $columnIndex = $this->columnIndex(strtoupper($matches[1]));
            $type = $cell->getAttribute('t');

            if ($type === 'inlineStr') {
                $values[$columnIndex] = $this->nodeText($xpath->query('./*[local-name()="is"]/*[local-name()="t"]', $cell));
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

    private function sharedStrings(DOMDocument $document): array
    {
        $strings = [];
        $xpath = new DOMXPath($document);
        foreach ($xpath->query('//*[local-name()="si"]') as $item) {
            $strings[] = $this->nodeText($xpath->query('.//*[local-name()="t"]', $item));
        }

        return $strings;
    }

    private function splitFullName(string $fullName): array
    {
        $clean = trim(preg_replace('/\s+/', ' ', $fullName) ?? $fullName);

        if (str_contains($clean, ',')) {
            $parts = array_values(array_filter(array_map('trim', explode(',', $clean)), static fn ($p) => $p !== ''));
            $lastName = $parts[0] ?? '';

            if (count($parts) >= 3) {
                return [
                    'last_name' => $lastName,
                    'first_name' => $parts[1],
                    'middle_name' => implode(' ', array_slice($parts, 2)),
                ];
            }

            return [
                'last_name' => $lastName,
                'first_name' => $parts[1] ?? '',
                'middle_name' => '',
            ];
        }

        $tokens = array_values(array_filter(explode(' ', $clean), static fn ($t) => $t !== ''));
        if (count($tokens) === 1) {
            return ['first_name' => $tokens[0], 'middle_name' => '', 'last_name' => ''];
        }

        $lastName = array_pop($tokens);

        return [
            'first_name' => implode(' ', $tokens),
            'middle_name' => '',
            'last_name' => $lastName ?? '',
        ];
    }

    private function parseXlsxPurePhp(string $path, ?GeminiService $gemini): array
    {
        $zip = SimpleXlsxZip::openEntries($path, self::MAX_XML_BYTES);
        $workbookXml = $zip->get('xl/workbook.xml') ?? throw new InvalidArgumentException('The XLSX workbook is missing workbook.xml.');
        $relationshipsXml = $zip->get('xl/_rels/workbook.xml.rels') ?? throw new InvalidArgumentException('The XLSX workbook is missing relationships.');
        $workbook = $this->loadXml($workbookXml);
        $relationships = $this->loadXml($relationshipsXml);
        $workbookXPath = new DOMXPath($workbook);
        $firstSheet = $workbookXPath->query('//*[local-name()="sheets"]/*[local-name()="sheet"]')->item(0);

        if (! $firstSheet instanceof DOMElement) {
            throw new InvalidArgumentException('The workbook does not contain a worksheet.');
        }

        $relationshipId = $firstSheet->getAttribute('r:id');
        $relationshipsXPath = new DOMXPath($relationships);
        $target = null;

        foreach ($relationshipsXPath->query('//*[local-name()="Relationship"]') as $relationship) {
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

        $sheetPath = str_starts_with($target, '/') ? ltrim($target, '/') : 'xl/' . ltrim($target, '/');
        if (! preg_match('#^xl/worksheets/[^/]+\.xml$#', $sheetPath)) {
            throw new InvalidArgumentException('The workbook worksheet reference is unsupported.');
        }

        $sheetXml = $zip->get($sheetPath) ?? throw new InvalidArgumentException('The workbook worksheet XML is missing.');
        $sheet = $this->loadXml($sheetXml);
        $sharedStringsXml = $zip->get('xl/sharedStrings.xml');
        $sharedStrings = $sharedStringsXml !== null ? $this->sharedStrings($this->loadXml($sharedStringsXml)) : [];

        $xpath = new DOMXPath($sheet);
        $rows = $xpath->query('//*[local-name()="sheetData"]/*[local-name()="row"]');
        $rawRows = [];

        foreach ($rows as $rowElement) {
            if (! $rowElement instanceof DOMElement) {
                continue;
            }
            $values = $this->xlsxRow($rowElement, $sharedStrings);
            if (! $this->hasValues($values)) {
                continue;
            }
            $rawRows[] = array_values($values);
            if (count($rawRows) > self::MAX_ROWS + 1) {
                throw new InvalidArgumentException('The workbook may contain at most 500 student rows.');
            }
        }

        if ($rawRows === []) {
            throw new InvalidArgumentException('The workbook is empty.');
        }

        $textPreview = implode("\n", array_map(
            static fn (array $r): string => implode("\t", array_map(static fn ($v) => (string) $v, $r)),
            array_slice($rawRows, 0, 200)
        ));

        return $this->normalizeTableRows($rawRows, $textPreview, $gemini);
    }

    private function extractMiddleFromFirstName(string $firstName): array
    {
        $clean = trim(preg_replace('/\s+/', ' ', $firstName) ?? $firstName);
        $tokens = array_values(array_filter(explode(' ', $clean), static fn ($t) => $t !== ''));

        if (count($tokens) >= 2) {
            $lastTok = $tokens[count($tokens) - 1];
            if (preg_match('/^[A-Za-z]\.?$/', $lastTok)) {
                array_pop($tokens);
                return [
                    'first_name' => implode(' ', $tokens),
                    'middle_name' => strtoupper(rtrim($lastTok, '.') . '.'),
                ];
            }
        }

        return ['first_name' => $clean, 'middle_name' => ''];
    }

    private function normalizeYearLevel(string $raw): string
    {
        $v = strtolower(trim($raw));
        return match (true) {
            in_array($v, ['1', '1st', '1st year', '1st yr', 'first', 'first year', 'freshman', 'i'], true) => 'First',
            in_array($v, ['2', '2nd', '2nd year', '2nd yr', 'second', 'second year', 'sophomore', 'ii'], true) => 'Second',
            in_array($v, ['3', '3rd', '3rd year', '3rd yr', 'third', 'third year', 'junior', 'iii'], true) => 'Third',
            in_array($v, ['4', '4th', '4th year', '4th yr', 'fourth', 'fourth year', 'senior', 'iv'], true) => 'Fourth',
            in_array($v, ['5', '5th', '5th year', '5th yr', 'fifth', 'fifth year', 'v'], true) => 'Fifth',
            preg_match('/^(?:grade\s*)?11$/i', $v) === 1 => 'Grade 11',
            preg_match('/^(?:grade\s*)?12$/i', $v) === 1 => 'Grade 12',
            default => trim($raw),
        };
    }
}

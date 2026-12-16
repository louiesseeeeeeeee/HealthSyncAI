<?php

namespace App\Services;

use App\Models\MedicalSupply;
use DOMDocument;
use DOMElement;
use DOMXPath;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use ZipArchive;

class MedicalSupplyImportParser
{
    private const MAX_ROWS = 500;

    private const MAX_XML_BYTES = 5_000_000;

    public function parse(string $path, string $extension, ?GeminiService $gemini = null): array
    {
        $ext = strtolower($extension);

        return match ($ext) {
            'csv', 'txt' => $this->parseCsvOrText($path, $gemini),
            'xlsx' => $this->parseXlsx($path, $gemini),
            default => throw new InvalidArgumentException('Upload a CSV, TXT, or XLSX file.'),
        };
    }

    private function parseCsvOrText(string $path, ?GeminiService $gemini): array
    {
        $rawContent = @file_get_contents($path);
        if ($rawContent === false || trim($rawContent) === '') {
            throw new InvalidArgumentException('The uploaded file is empty.');
        }

        $rawContent = preg_replace('/^\xEF\xBB\xBF/', '', $rawContent) ?? $rawContent;

        $firstLine = strtok($rawContent, "\r\n") ?: '';
        $delimiter = ',';
        if (substr_count($firstLine, "\t") > substr_count($firstLine, ',')) {
            $delimiter = "\t";
        } elseif (substr_count($firstLine, ';') > substr_count($firstLine, ',')) {
            $delimiter = ';';
        }

        $file = fopen($path, 'rb');
        if ($file === false) {
            throw new RuntimeException('The uploaded file could not be read.');
        }

        try {
            $rows = [];
            while (($data = fgetcsv($file, 0, $delimiter)) !== false) {
                if ($data === [null] || count($data) === 0) {
                    continue;
                }
                $data[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) ($data[0] ?? '')) ?? (string) ($data[0] ?? '');
                if ($this->hasValues($data)) {
                    $rows[] = $data;
                }
                if (count($rows) > self::MAX_ROWS + 1) {
                    throw new InvalidArgumentException('The file may contain at most 500 supply rows.');
                }
            }

            if ($rows === []) {
                throw new InvalidArgumentException('The file contains no readable rows.');
            }

            return $this->normalizeTableRows($rows, $rawContent, $gemini);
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
            $sharedStrings = [];
            if ($archive->locateName('xl/sharedStrings.xml') !== false) {
                $sharedStrings = $this->sharedStrings($this->loadXml($this->readArchiveXml($archive, 'xl/sharedStrings.xml')));
            }

            $xpath = new DOMXPath($sheet);
            $rowNodes = $xpath->query('//*[local-name()="sheetData"]/*[local-name()="row"]');
            $rawRows = [];

            foreach ($rowNodes as $rowElement) {
                if (! $rowElement instanceof DOMElement) {
                    continue;
                }
                $values = $this->xlsxRow($rowElement, $sharedStrings);
                if ($this->hasValues($values)) {
                    $rawRows[] = array_values($values);
                }
                if (count($rawRows) > self::MAX_ROWS + 1) {
                    throw new InvalidArgumentException('The workbook may contain at most 500 supply rows.');
                }
            }

            if ($rawRows === []) {
                throw new InvalidArgumentException('The workbook is empty.');
            }

            $textPreview = implode("\n", array_map(fn (array $r): string => implode("\t", $r), array_slice($rawRows, 0, 200)));

            return $this->normalizeTableRows($rawRows, $textPreview, $gemini);
        } finally {
            $archive->close();
        }
    }

    private function normalizeTableRows(array $rows, string $rawText, ?GeminiService $gemini): array
    {
        $firstRow = $rows[0] ?? [];
        $columnMap = $this->mapHeaders($firstRow);

        if (in_array('name', $columnMap, true)) {
            $parsed = [];
            foreach (array_slice($rows, 1) as $values) {
                $item = $this->mapValuesWithHeaders($columnMap, $values);
                if ($item['name'] !== '') {
                    $parsed[] = $item;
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

        $fallback = [];
        foreach ($rows as $idx => $values) {
            $first = trim((string) ($values[0] ?? ''));
            if ($first === '' || ($idx === 0 && in_array(strtolower($first), ['item', 'item name', 'supply', 'supply name', 'name', 'medicine', 'product'], true))) {
                continue;
            }

            $stock = 0;
            $unit = 'pieces';
            $category = null;
            $expDate = null;
            $reorder = 10;
            $notes = null;

            foreach (array_slice($values, 1) as $cell) {
                $val = trim((string) $cell);
                if ($val === '') {
                    continue;
                }
                if (in_array(strtolower($val), MedicalSupply::UNITS, true)) {
                    $unit = strtolower($val);
                } elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/', $val) || (strtotime($val) !== false && preg_match('/[\/\-]/', $val))) {
                    $expDate = date('Y-m-d', strtotime($val));
                } elseif (is_numeric($val) && $stock === 0) {
                    $stock = max(0, (int) $val);
                } elseif (is_numeric($val)) {
                    $reorder = max(0, (int) $val);
                } elseif ($category === null) {
                    $category = mb_substr($val, 0, 100);
                } elseif ($notes === null) {
                    $notes = mb_substr($val, 0, 255);
                }
            }

            $fallback[] = [
                'name' => mb_substr($first, 0, 150),
                'category' => $category,
                'stock' => $stock,
                'unit' => $unit,
                'expiration_date' => $expDate,
                'reorder_level' => $reorder,
                'notes' => $notes,
            ];
        }

        return $fallback;
    }

    private function parseWithAi(string $rawText, GeminiService $gemini): array
    {
        try {
            $allowedUnits = implode(', ', MedicalSupply::UNITS);
            $systemInstruction = "You are a medical inventory data parser for a school clinic. Extract all medical supply items from the uploaded file regardless of column order, header names, or unstructured text format. Return ONLY a valid JSON array with keys: name (string), category (string|null, e.g. 'Medicine', 'First Aid Supply', 'Disinfectant'), stock (int, default 0), unit (one of: {$allowedUnits}, default pieces), expiration_date (YYYY-MM-DD|null), reorder_level (int, default 10), notes (string|null, e.g. '100ml per bottle').";

            $clipped = mb_substr($rawText, 0, 18000);
            $response = $gemini->generateText(
                [['role' => 'user', 'content' => "Parse these medical supplies into JSON:\n\n" . $clipped]],
                $systemInstruction,
            );

            $cleaned = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', trim($response)) ?? trim($response);
            $decoded = json_decode($cleaned, true);

            if (! is_array($decoded)) {
                return [];
            }

            $results = [];
            foreach ($decoded as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $name = trim((string) ($item['name'] ?? ''));
                if ($name === '') {
                    continue;
                }
                $rawUnit = strtolower(trim((string) ($item['unit'] ?? 'pieces')));
                $unitAliases = [
                    'pc' => 'pieces', 'pcs' => 'pieces', 'piece' => 'pieces', 'each' => 'pieces',
                    'tab' => 'tablets', 'tabs' => 'tablets', 'tablet' => 'tablets',
                    'cap' => 'capsules', 'caps' => 'capsules', 'capsule' => 'capsules',
                    'bot' => 'bottles', 'btl' => 'bottles', 'bottle' => 'bottles',
                    'pack' => 'packs', 'box' => 'packs', 'boxes' => 'packs',
                    'roll' => 'rolls', 'strip' => 'strips', 'pad' => 'pads',
                    'sachet' => 'sachets', 'stick' => 'sticks',
                ];
                $unit = $unitAliases[$rawUnit] ?? $rawUnit;
                if (! in_array($unit, MedicalSupply::UNITS, true)) {
                    $unit = 'pieces';
                }
                $exp = trim((string) ($item['expiration_date'] ?? ''));
                $expDate = ($exp !== '' && strtotime($exp) !== false) ? date('Y-m-d', strtotime($exp)) : null;

                $results[] = [
                    'name' => mb_substr($name, 0, 150),
                    'category' => filled($item['category'] ?? null) ? mb_substr(trim((string) $item['category']), 0, 100) : null,
                    'stock' => max(0, (int) ($item['stock'] ?? 0)),
                    'unit' => $unit,
                    'expiration_date' => $expDate,
                    'reorder_level' => max(0, (int) ($item['reorder_level'] ?? 10)),
                    'notes' => filled($item['notes'] ?? null) ? mb_substr(trim((string) $item['notes']), 0, 255) : null,
                ];
            }

            return $results;
        } catch (Throwable) {
            return [];
        }
    }

    private function mapHeaders(array $headers): array
    {
        $aliases = [
            'name' => ['item_name', 'itemname', 'supply_name', 'supplyname', 'name', 'supply', 'item', 'medicine', 'medicine_name', 'product', 'product_name', 'particulars', 'medical_supply', 'drug_name'],
            'category' => ['category', 'type', 'classification', 'class', 'group', 'supply_type'],
            'stock' => ['stock', 'initial_stock', 'quantity', 'qty', 'quantity_on_hand', 'on_hand', 'balance', 'count', 'current_stock', 'available'],
            'unit' => ['unit', 'units', 'uom', 'unit_of_measure', 'packaging', 'measure'],
            'expiration_date' => ['expiration_date', 'expiration', 'expiry_date', 'expiry', 'exp_date', 'exp', 'best_before', 'valid_until'],
            'reorder_level' => ['reorder_threshold', 'reorder_level', 'reorder', 'reorder_at', 'minimum_stock', 'min_stock', 'threshold', 'alert_level'],
            'notes' => ['note', 'notes', 'description', 'desc', 'remarks', 'details', 'specification', 'specs', 'size', 'volume'],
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

        return $columns;
    }

    private function mapValuesWithHeaders(array $columns, array $values): array
    {
        $row = [
            'name' => '',
            'category' => null,
            'stock' => 0,
            'unit' => 'pieces',
            'expiration_date' => null,
            'reorder_level' => 10,
            'notes' => null,
        ];

        foreach ($columns as $index => $field) {
            $val = trim((string) ($values[$index] ?? ''));
            if ($val === '') {
                continue;
            }

            if ($field === 'name') {
                $row['name'] = mb_substr($val, 0, 150);
            } elseif ($field === 'category') {
                $row['category'] = mb_substr($val, 0, 100);
            } elseif ($field === 'stock') {
                $row['stock'] = max(0, (int) preg_replace('/[^0-9]/', '', $val));
            } elseif ($field === 'reorder_level') {
                $row['reorder_level'] = max(0, (int) preg_replace('/[^0-9]/', '', $val));
            } elseif ($field === 'unit') {
                $u = strtolower($val);
                $map = [
                    'pc' => 'pieces', 'pcs' => 'pieces', 'piece' => 'pieces', 'each' => 'pieces',
                    'tab' => 'tablets', 'tabs' => 'tablets', 'tablet' => 'tablets',
                    'cap' => 'capsules', 'caps' => 'capsules', 'capsule' => 'capsules',
                    'bot' => 'bottles', 'btl' => 'bottles', 'bottle' => 'bottles',
                    'pack' => 'packs', 'box' => 'packs', 'boxes' => 'packs',
                    'roll' => 'rolls', 'strip' => 'strips', 'pad' => 'pads',
                    'sachet' => 'sachets', 'stick' => 'sticks',
                ];
                $resolved = $map[$u] ?? $u;
                $row['unit'] = in_array($resolved, MedicalSupply::UNITS, true) ? $resolved : 'pieces';
            } elseif ($field === 'expiration_date') {
                $cleanDate = trim($val);
                if (is_numeric($cleanDate)) {
                    $row['expiration_date'] = $this->excelDate($cleanDate);
                } elseif (preg_match('/^(\d{4})[\/-](\d{1,2})$/', $cleanDate, $dm)) {
                    $row['expiration_date'] = date('Y-m-t', strtotime($dm[1] . '-' . str_pad($dm[2], 2, '0', STR_PAD_LEFT) . '-01'));
                } elseif (preg_match('/^(\d{1,2})[\/-](\d{4})$/', $cleanDate, $dm)) {
                    $row['expiration_date'] = date('Y-m-t', strtotime($dm[2] . '-' . str_pad($dm[1], 2, '0', STR_PAD_LEFT) . '-01'));
                } elseif (strtotime($cleanDate) !== false) {
                    $row['expiration_date'] = date('Y-m-d', strtotime($cleanDate));
                }
            } elseif ($field === 'notes') {
                $row['notes'] = mb_substr($val, 0, 255);
            }
        }

        return $row;
    }

    private function hasValues(array $row): bool
    {
        foreach ($row as $value) {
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
            if (! preg_match('/^([A-Z]+)/', $reference, $matches)) {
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

    private function excelDate(string $serial): ?string
    {
        $days = (int) floor((float) $serial);
        if ($days < 1 || $days > 100_000) {
            return null;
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

    private function parseXlsxPurePhp(string $path, ?GeminiService $gemini = null): array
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
                throw new InvalidArgumentException('The workbook may contain at most 500 supply rows.');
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
}

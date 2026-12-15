<?php

namespace App\Support;

use DateTimeImmutable;
use DOMDocument;
use DOMElement;
use DOMXPath;
use InvalidArgumentException;
use RuntimeException;
use ZipArchive;

/**
 * Minimal single-sheet .xlsx reader and writer.
 */
class Xlsx
{
    public const MIME_TYPE = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    private const MAIN_NAMESPACE = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const OFFICE_RELATIONSHIP_NAMESPACE = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private const PACKAGE_RELATIONSHIP_NAMESPACE = 'http://schemas.openxmlformats.org/package/2006/relationships';

    private const MAX_PART_BYTES = 20971520;

    private const MAX_ROWS = 100000;

    private const MAX_COLUMNS = 100;

    private const INVALID_FILE_MESSAGE = 'Upload an .xlsx file saved from the downloaded template.';

    /**
     * @var list<int>
     */
    private const BUILT_IN_DATE_FORMATS = [14, 15, 16, 17, 18, 19, 20, 21, 22, 27, 28, 29, 30, 31, 32, 33, 34, 35, 36, 45, 46, 47, 50, 51, 52, 53, 54, 55, 56, 57, 58];

    /**
     * Build an .xlsx workbook. The first row is styled as the header.
     *
     * @param  list<list<string|int|float|null>>  $rows
     * @param  list<int>  $columnWidths  Column widths in characters.
     * @param  list<array{type: string, operator?: string, range: string, formula: string}>  $validations
     */
    public static function write(string $sheetName, array $rows, array $columnWidths = [], array $validations = []): string
    {
        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="'.self::MAIN_NAMESPACE.'">';

        if ($columnWidths !== []) {
            $sheetXml .= '<cols>';

            foreach ($columnWidths as $index => $width) {
                $column = $index + 1;
                $sheetXml .= '<col min="'.$column.'" max="'.$column.'" width="'.$width.'" customWidth="1"/>';
            }

            $sheetXml .= '</cols>';
        }

        $sheetXml .= '<sheetData>';

        foreach ($rows as $rowIndex => $row) {
            $rowNumber = $rowIndex + 1;
            $sheetXml .= '<row r="'.$rowNumber.'"'.($rowIndex === 0 ? ' ht="22" customHeight="1"' : '').'>';

            foreach ($row as $columnIndex => $value) {
                if ($value === null || $value === '') {
                    continue;
                }

                $reference = self::columnName($columnIndex).$rowNumber;
                $style = $rowIndex === 0 ? ' s="1"' : '';

                $sheetXml .= is_string($value)
                    ? '<c r="'.$reference.'"'.$style.' t="inlineStr"><is><t xml:space="preserve">'.self::escape($value).'</t></is></c>'
                    : '<c r="'.$reference.'"'.$style.'><v>'.$value.'</v></c>';
            }

            $sheetXml .= '</row>';
        }

        $sheetXml .= '</sheetData>';

        if ($validations !== []) {
            $sheetXml .= '<dataValidations count="'.count($validations).'">';

            foreach ($validations as $validation) {
                $sheetXml .= '<dataValidation type="'.$validation['type'].'"'
                    .(isset($validation['operator']) ? ' operator="'.$validation['operator'].'"' : '')
                    .' allowBlank="1" showErrorMessage="1" sqref="'.$validation['range'].'">'
                    .'<formula1>'.self::escape($validation['formula']).'</formula1></dataValidation>';
            }

            $sheetXml .= '</dataValidations>';
        }

        $sheetXml .= '</worksheet>';

        return self::package($sheetName, $sheetXml);
    }

    /**
     * Read the first worksheet. Date-formatted cells are returned as Y-m-d.
     *
     * @return list<array{row_number: int, cells: list<string>}>
     *
     * @throws InvalidArgumentException
     */
    public static function read(string $path): array
    {
        if ($path === '' || ! is_readable($path)) {
            throw new InvalidArgumentException('The uploaded Excel file cannot be read.');
        }

        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new InvalidArgumentException(self::INVALID_FILE_MESSAGE);
        }

        try {
            $sheet = self::part($zip, self::sheetPath($zip));
            $sharedStrings = self::sharedStrings($zip);
            $dateStyles = self::dateStyles($zip);
        } finally {
            $zip->close();
        }

        $xpath = new DOMXPath($sheet);
        $xpath->registerNamespace('m', self::MAIN_NAMESPACE);
        $rowNodes = $xpath->query('//m:sheetData/m:row');
        $rows = [];
        $nextRowNumber = 1;

        foreach ($rowNodes ?: [] as $rowNode) {
            if (! $rowNode instanceof DOMElement) {
                continue;
            }

            $rowNumber = (int) ($rowNode->getAttribute('r') ?: $nextRowNumber);
            $nextRowNumber = $rowNumber + 1;
            $cells = [];
            $nextColumnIndex = 0;

            foreach ($rowNode->getElementsByTagNameNS(self::MAIN_NAMESPACE, 'c') as $cellNode) {
                $reference = $cellNode->getAttribute('r');
                $columnIndex = $reference === ''
                    ? $nextColumnIndex
                    : self::columnIndex($reference);
                $nextColumnIndex = $columnIndex + 1;

                if ($columnIndex >= self::MAX_COLUMNS) {
                    throw new InvalidArgumentException('The Excel file has too many columns.');
                }

                $cells[$columnIndex] = self::cellValue($cellNode, $sharedStrings, $dateStyles);
            }

            $dense = $cells === [] ? [] : array_values(array_replace(array_fill(0, max(array_keys($cells)) + 1, ''), $cells));

            while ($dense !== [] && end($dense) === '') {
                array_pop($dense);
            }

            if ($dense === []) {
                continue;
            }

            if (count($rows) >= self::MAX_ROWS) {
                throw new InvalidArgumentException('The Excel file has too many rows.');
            }

            $rows[] = ['row_number' => $rowNumber, 'cells' => $dense];
        }

        return $rows;
    }

    private static function package(string $sheetName, string $sheetXml): string
    {
        $sheetName = substr(preg_replace('/[\[\]:*?\/\\\\]/', '', $sheetName) ?? '', 0, 31) ?: 'Sheet1';
        $header = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $parts = [
            '[Content_Types].xml' => $header
                .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                .'<Default Extension="xml" ContentType="application/xml"/>'
                .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
                .'</Types>',
            '_rels/.rels' => $header
                .'<Relationships xmlns="'.self::PACKAGE_RELATIONSHIP_NAMESPACE.'">'
                .'<Relationship Id="rId1" Type="'.self::OFFICE_RELATIONSHIP_NAMESPACE.'/officeDocument" Target="xl/workbook.xml"/>'
                .'</Relationships>',
            'xl/workbook.xml' => $header
                .'<workbook xmlns="'.self::MAIN_NAMESPACE.'" xmlns:r="'.self::OFFICE_RELATIONSHIP_NAMESPACE.'">'
                .'<sheets><sheet name="'.self::escape($sheetName).'" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => $header
                .'<Relationships xmlns="'.self::PACKAGE_RELATIONSHIP_NAMESPACE.'">'
                .'<Relationship Id="rId1" Type="'.self::OFFICE_RELATIONSHIP_NAMESPACE.'/worksheet" Target="worksheets/sheet1.xml"/>'
                .'<Relationship Id="rId2" Type="'.self::OFFICE_RELATIONSHIP_NAMESPACE.'/styles" Target="styles.xml"/>'
                .'</Relationships>',
            'xl/styles.xml' => $header
                .'<styleSheet xmlns="'.self::MAIN_NAMESPACE.'">'
                .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font>'
                .'<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font></fonts>'
                .'<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
                .'<fill><patternFill patternType="solid"><fgColor rgb="FF1F4E79"/><bgColor indexed="64"/></patternFill></fill></fills>'
                .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
                .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
                .'<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
                .'<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1">'
                .'<alignment horizontal="center" vertical="center"/></xf></cellXfs>'
                .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
                .'</styleSheet>',
            'xl/worksheets/sheet1.xml' => $sheetXml,
        ];

        $path = tempnam(sys_get_temp_dir(), 'xlsx');

        if ($path === false) {
            throw new RuntimeException('Unable to create a temporary Excel file.');
        }

        try {
            $zip = new ZipArchive;

            if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Unable to create the Excel file.');
            }

            foreach ($parts as $name => $contents) {
                $zip->addFromString($name, $contents);
            }

            if (! $zip->close()) {
                throw new RuntimeException('Unable to write the Excel file.');
            }

            $contents = file_get_contents($path);

            if ($contents === false) {
                throw new RuntimeException('Unable to read the generated Excel file.');
            }

            return $contents;
        } finally {
            @unlink($path);
        }
    }

    private static function sheetPath(ZipArchive $zip): string
    {
        $workbook = self::part($zip, 'xl/workbook.xml');
        $sheetNode = $workbook->getElementsByTagNameNS(self::MAIN_NAMESPACE, 'sheet')->item(0);

        if (! $sheetNode instanceof DOMElement) {
            throw new InvalidArgumentException(self::INVALID_FILE_MESSAGE);
        }

        $relationshipId = $sheetNode->getAttributeNS(self::OFFICE_RELATIONSHIP_NAMESPACE, 'id');
        $relationships = self::part($zip, 'xl/_rels/workbook.xml.rels');

        foreach ($relationships->getElementsByTagNameNS(self::PACKAGE_RELATIONSHIP_NAMESPACE, 'Relationship') as $relationship) {
            if ($relationship->getAttribute('Id') !== $relationshipId) {
                continue;
            }

            $target = $relationship->getAttribute('Target');

            if (str_contains($target, '..')) {
                break;
            }

            return str_starts_with($target, '/') ? ltrim($target, '/') : 'xl/'.$target;
        }

        throw new InvalidArgumentException(self::INVALID_FILE_MESSAGE);
    }

    /**
     * @return list<string>
     */
    private static function sharedStrings(ZipArchive $zip): array
    {
        if ($zip->statName('xl/sharedStrings.xml') === false) {
            return [];
        }

        $xpath = new DOMXPath(self::part($zip, 'xl/sharedStrings.xml'));
        $xpath->registerNamespace('m', self::MAIN_NAMESPACE);
        $strings = [];

        foreach ($xpath->query('//m:sst/m:si') ?: [] as $item) {
            $text = '';

            foreach ($item instanceof DOMElement ? $item->getElementsByTagNameNS(self::MAIN_NAMESPACE, 't') : [] as $textNode) {
                if ($textNode->parentNode?->localName !== 'rPh') {
                    $text .= $textNode->textContent;
                }
            }

            $strings[] = $text;
        }

        return $strings;
    }

    /**
     * @return array<int, bool>
     */
    private static function dateStyles(ZipArchive $zip): array
    {
        if ($zip->statName('xl/styles.xml') === false) {
            return [];
        }

        $xpath = new DOMXPath(self::part($zip, 'xl/styles.xml'));
        $xpath->registerNamespace('m', self::MAIN_NAMESPACE);
        $customFormats = [];

        foreach ($xpath->query('//m:numFmts/m:numFmt') ?: [] as $format) {
            if ($format instanceof DOMElement) {
                $customFormats[(int) $format->getAttribute('numFmtId')] = $format->getAttribute('formatCode');
            }
        }

        $dateStyles = [];

        foreach ($xpath->query('//m:cellXfs/m:xf') ?: [] as $index => $style) {
            if (! $style instanceof DOMElement) {
                continue;
            }

            $formatId = (int) $style->getAttribute('numFmtId');
            $dateStyles[$index] = in_array($formatId, self::BUILT_IN_DATE_FORMATS, true)
                || (isset($customFormats[$formatId]) && self::isDateFormat($customFormats[$formatId]));
        }

        return $dateStyles;
    }

    private static function isDateFormat(string $formatCode): bool
    {
        $stripped = preg_replace('/"[^"]*"|\\\\.|\[[^\]]*\]/', '', $formatCode) ?? '';

        return preg_match('/[dmyhs]/i', $stripped) === 1;
    }

    /**
     * @param  list<string>  $sharedStrings
     * @param  array<int, bool>  $dateStyles
     */
    private static function cellValue(DOMElement $cell, array $sharedStrings, array $dateStyles): string
    {
        $type = $cell->getAttribute('t');
        $valueNode = $cell->getElementsByTagNameNS(self::MAIN_NAMESPACE, 'v')->item(0);
        $value = $valueNode instanceof DOMElement ? $valueNode->textContent : '';

        if ($type === 'inlineStr') {
            $text = '';

            foreach ($cell->getElementsByTagNameNS(self::MAIN_NAMESPACE, 't') as $textNode) {
                $text .= $textNode->textContent;
            }

            return trim($text);
        }

        if ($type === 's') {
            return trim($sharedStrings[(int) $value] ?? '');
        }

        if ($type === 'e') {
            return '';
        }

        if ($type === 'str' || $type === 'd') {
            return trim($value);
        }

        if ($type === 'b') {
            return $value === '1' ? '1' : '0';
        }

        $value = trim($value);

        if ($value === '' || ! is_numeric($value)) {
            return $value;
        }

        $style = $cell->getAttribute('s');

        if ($style !== '' && ($dateStyles[(int) $style] ?? false)) {
            return self::dateFromSerial((float) $value) ?? $value;
        }

        if (stripos($value, 'e') !== false) {
            return rtrim(rtrim(sprintf('%.10F', (float) $value), '0'), '.');
        }

        return $value;
    }

    private static function dateFromSerial(float $serial): ?string
    {
        $days = (int) floor($serial);

        if ($days < 1 || $days > 2958465) {
            return null;
        }

        $seconds = (int) round(($serial - $days) * 86400);
        $date = (new DateTimeImmutable('1899-12-30 00:00:00'))->modify("+{$days} days");

        return $seconds === 0
            ? $date->format('Y-m-d')
            : $date->modify("+{$seconds} seconds")->format('Y-m-d H:i:s');
    }

    private static function part(ZipArchive $zip, string $name): DOMDocument
    {
        $stat = $zip->statName($name);

        if ($stat === false) {
            throw new InvalidArgumentException(self::INVALID_FILE_MESSAGE);
        }

        if ($stat['size'] > self::MAX_PART_BYTES) {
            throw new InvalidArgumentException('The Excel file is too large to import.');
        }

        $contents = $zip->getFromName($name, self::MAX_PART_BYTES + 1);

        if (
            $contents === false
            || strlen($contents) > self::MAX_PART_BYTES
            || stripos($contents, '<!DOCTYPE') !== false
            || stripos($contents, '<!ENTITY') !== false
        ) {
            throw new InvalidArgumentException(self::INVALID_FILE_MESSAGE);
        }

        $document = new DOMDocument;
        $previousErrorSetting = libxml_use_internal_errors(true);

        try {
            $loaded = $document->loadXML($contents, LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrorSetting);
        }

        if (! $loaded) {
            throw new InvalidArgumentException(self::INVALID_FILE_MESSAGE);
        }

        return $document;
    }

    private static function columnName(int $index): string
    {
        $name = '';

        for ($number = $index + 1; $number > 0; $number = intdiv($number - 1, 26)) {
            $name = chr(65 + ($number - 1) % 26).$name;
        }

        return $name;
    }

    private static function columnIndex(string $reference): int
    {
        $letters = strtoupper(preg_replace('/[^A-Za-z]/', '', $reference) ?? '');
        $index = 0;

        foreach (str_split($letters) as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }

        return max(0, $index - 1);
    }

    private static function escape(string $value): string
    {
        $value = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', $value) ?? '';

        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}

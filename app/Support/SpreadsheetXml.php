<?php

namespace App\Support;

use SimpleXMLElement;

class SpreadsheetXml
{
    public const NAMESPACE_URI = 'urn:schemas-microsoft-com:office:spreadsheet';

    /**
     * @param  list<list<string>>  $rows
     * @param  list<int>|null  $columnWidths
     */
    public static function template(
        string $sheet,
        array $rows,
        bool $textCells = false,
        bool $styledHeader = false,
        ?array $columnWidths = null,
        bool $wrapHeader = false,
        ?int $headerRowHeight = null,
    ): string {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<?mso-application progid="Excel.Sheet"?>'."\n";
        $xml .= '<Workbook xmlns="'.self::NAMESPACE_URI.'" xmlns:ss="'.self::NAMESPACE_URI.'">';
        if ($textCells || $styledHeader) {
            $xml .= '<Styles>';
            if ($textCells) {
                $xml .= '<Style ss:ID="Default" ss:Name="Normal"><NumberFormat ss:Format="@"/></Style>';
            }
            if ($styledHeader) {
                $xml .= '<Style ss:ID="HeaderStyle"><Font ss:Bold="1" ss:Color="#FFFFFF"/>'
                    .'<Interior ss:Color="#10B981" ss:Pattern="Solid"/>'
                    .'<Alignment ss:Horizontal="Center" ss:Vertical="Center"'
                    .($wrapHeader ? ' ss:WrapText="1"' : '')
                    .'/></Style>';
            }
            $xml .= '</Styles>';
        }
        $xml .= '<Worksheet ss:Name="'.self::escape($sheet).'"><Table>';

        foreach ($columnWidths ?? [] as $width) {
            $xml .= '<Column ss:Width="'.$width.'" ss:AutoFitWidth="0"/>';
        }

        foreach ($rows as $rowIndex => $row) {
            $xml .= $styledHeader && $rowIndex === 0
                ? '<Row ss:Height="'.($headerRowHeight ?? 26).'">'
                : '<Row>';
            foreach ($row as $value) {
                $style = $styledHeader && $rowIndex === 0 ? ' ss:StyleID="HeaderStyle"' : '';
                $xml .= '<Cell'.$style.'><Data ss:Type="String">'.self::escape($value).'</Data></Cell>';
            }
            $xml .= '</Row>';
        }

        return $xml.'</Table></Worksheet></Workbook>';
    }

    /** @return array<int, string> */
    public static function rowValues(SimpleXMLElement $row): array
    {
        $row->registerXPathNamespace('ss', self::NAMESPACE_URI);
        $values = [];
        $position = 0;
        foreach ($row->xpath('ss:Cell') ?: [] as $cell) {
            $attributes = $cell->attributes(self::NAMESPACE_URI);
            if (isset($attributes['Index'])) {
                $position = max(0, (int) $attributes['Index'] - 1);
            }

            $cell->registerXPathNamespace('ss', self::NAMESPACE_URI);
            $data = $cell->xpath('ss:Data') ?: [];
            $values[$position] = isset($data[0]) ? (string) $data[0] : '';
            $position += 1 + (isset($attributes['MergeAcross']) ? (int) $attributes['MergeAcross'] : 0);
        }

        return $values;
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}

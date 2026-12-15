<?php

use App\Support\Xlsx;

function xlsxWorkbookFixture(string $sheetXml, string $stylesXml, string $sharedStringsXml): string
{
    $path = tempnam(sys_get_temp_dir(), 'xlsx-test');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('[Content_Types].xml', '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
    $zip->addFromString('xl/workbook.xml', '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Data" sheetId="1" r:id="rId3"/></sheets></workbook>');
    $zip->addFromString('xl/_rels/workbook.xml.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId3" Type="worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
    $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
    $zip->addFromString('xl/styles.xml', $stylesXml);
    $zip->addFromString('xl/sharedStrings.xml', $sharedStringsXml);
    $zip->close();

    return $path;
}

test('a written workbook is read back with its text and numbers', function () {
    $contents = Xlsx::write('Data', [
        ['Name', 'Amount', 'Notes'],
        ['Zoë & <Co>', 1500, ''],
        [null, 12.5, 'last'],
    ]);
    $path = tempnam(sys_get_temp_dir(), 'xlsx-test');
    file_put_contents($path, $contents);

    $rows = Xlsx::read($path);
    unlink($path);

    expect(str_starts_with($contents, 'PK'))->toBeTrue()
        ->and($rows)->toBe([
            ['row_number' => 1, 'cells' => ['Name', 'Amount', 'Notes']],
            ['row_number' => 2, 'cells' => ['Zoë & <Co>', '1500']],
            ['row_number' => 3, 'cells' => ['', '12.5', 'last']],
        ]);
});

test('a workbook saved by Excel is read with shared strings, gaps, and date cells', function () {
    $sheet = '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
        .'<row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c><c r="D1" t="s"><v>2</v></c></row>'
        .'<row r="2"><c r="A2" t="s"><v>3</v></c><c r="B2" s="1"><v>46371</v></c><c r="C2" s="2"><v>46371.5</v></c><c r="D2"><v>2170</v></c><c r="E2" s="2"/></row>'
        .'<row r="3"><c r="A3" s="2"/></row>'
        .'<row r="4"><c r="A4" t="str"><v>formula text</v></c><c r="B4"><v>1.0000000000000001E-2</v></c></row>'
        .'</sheetData></worksheet>';
    $styles = '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        .'<numFmts count="1"><numFmt numFmtId="164" formatCode="dd\-mm\-yyyy\ hh:mm"/></numFmts>'
        .'<cellXfs count="3"><xf numFmtId="0"/><xf numFmtId="14"/><xf numFmtId="164"/></cellXfs></styleSheet>';
    $sharedStrings = '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        .'<si><t>employee_code</t></si><si><t>request_date</t></si><si><t>amount</t></si>'
        .'<si><r><t>Y12</t></r><r><t>34-56</t></r></si></sst>';
    $path = xlsxWorkbookFixture($sheet, $styles, $sharedStrings);

    $rows = Xlsx::read($path);
    unlink($path);

    expect($rows)->toBe([
        ['row_number' => 1, 'cells' => ['employee_code', 'request_date', '', 'amount']],
        ['row_number' => 2, 'cells' => ['Y1234-56', '2026-12-15', '2026-12-15 12:00:00', '2170']],
        ['row_number' => 4, 'cells' => ['formula text', '0.01']],
    ]);
});

test('files that are not xlsx workbooks are rejected', function () {
    $path = tempnam(sys_get_temp_dir(), 'xlsx-test');
    file_put_contents($path, "employee_code,amount\nEMP1,10\n");

    expect(fn () => Xlsx::read($path))->toThrow(InvalidArgumentException::class, 'Upload an .xlsx file');

    unlink($path);
});

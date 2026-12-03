<?php

use App\Models\BenefitDocument;
use App\Services\BenefitPdfWatermarkService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function (): void {
    Storage::fake('local');
});

test('watermarks every page of the approved claim form', function () {
    $pdf = new FPDF;
    $pdf->AddPage();
    $pdf->SetFont('Arial', '', 12);
    $pdf->Text(10, 20, 'First claim page');
    $pdf->AddPage();
    $pdf->Text(10, 20, 'Second claim page');

    $sourcePath = 'benefits/requests/25/claim-form.pdf';
    expect(Storage::disk('local')->put($sourcePath, $pdf->Output('S')))->toBeTrue();

    $document = new BenefitDocument([
        'benefit_request_id' => 25,
        'document_name' => 'approved claim form',
        'document_file' => $sourcePath,
        'status' => 'submitted',
    ]);

    $approvedPath = app(BenefitPdfWatermarkService::class)->watermark($document);
    $approvedPdf = Storage::disk('local')->get($approvedPath);
    preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $approvedPdf, $streams);
    $decodedStreams = array_map(
        fn (string $stream): string => gzuncompress($stream) ?: '',
        $streams[1],
    );

    expect($approvedPath)->not->toBe($sourcePath)
        ->and(substr_count(implode('', $decodedStreams), 'APPROVED'))->toBe(2);
});

test('rejects a claim form that is not a PDF', function () {
    $document = new BenefitDocument([
        'benefit_request_id' => 25,
        'document_name' => 'approved claim form',
        'document_file' => 'benefits/requests/25/claim-form.png',
        'status' => 'submitted',
    ]);

    expect(fn () => app(BenefitPdfWatermarkService::class)->watermark($document))
        ->toThrow(ValidationException::class);
});

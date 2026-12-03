<?php

namespace App\Services;

use App\Models\BenefitDocument;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use setasign\Fpdi\Fpdi;

class BenefitPdfWatermarkService
{
    public function watermark(BenefitDocument $document): string
    {
        if (strtolower(pathinfo($document->document_file, PATHINFO_EXTENSION)) !== 'pdf') {
            throw ValidationException::withMessages([
                'documents' => ['The approved claim form must be a PDF.'],
            ]);
        }

        $disk = Storage::disk('local');

        if (! $disk->exists($document->document_file)) {
            throw new RuntimeException('The claim form file is not available for approval.');
        }

        $pdf = new Fpdi;
        $pageCount = $pdf->setSourceFile($disk->path($document->document_file));

        if ($pageCount < 1) {
            throw new RuntimeException('The claim form PDF does not contain any pages.');
        }

        for ($pageNumber = 1; $pageNumber <= $pageCount; $pageNumber++) {
            $templateId = $pdf->importPage($pageNumber);
            $pageSize = $pdf->getTemplateSize($templateId);

            if (! is_array($pageSize)) {
                throw new RuntimeException('The claim form PDF page size could not be determined.');
            }

            $pdf->AddPage($pageSize['orientation'], [
                $pageSize['width'],
                $pageSize['height'],
            ]);
            $pdf->useTemplate($templateId);
            $pdf->SetFont('Arial', 'B', 24);
            $pdf->SetTextColor(190, 0, 0);

            $label = 'APPROVED';
            $x = max(0, ($pageSize['width'] - $pdf->GetStringWidth($label)) / 2);
            $y = $pageSize['height'] / 2;

            $pdf->Text($x, $y, $label);
        }

        $contents = $pdf->Output('S');

        if (! is_string($contents) || $contents === '') {
            throw new RuntimeException('The approved claim PDF could not be generated.');
        }

        $approvedPath = 'benefits/requests/'.$document->benefit_request_id
            .'/approved/'.Str::uuid().'.pdf';

        if (! $disk->put($approvedPath, $contents)) {
            throw new RuntimeException('The approved claim PDF could not be saved.');
        }

        return $approvedPath;
    }
}

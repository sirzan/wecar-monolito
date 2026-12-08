<?php

namespace App\Services;

use App\Models\SiteSetting;
use Barryvdh\DomPDF\Facade\Pdf;

class FinancingQuotePdfService
{
    /**
     * @param  array<string, mixed>  $quote
     */
    public function pdf(array $quote): \Barryvdh\DomPDF\PDF
    {
        $logo = $this->imageDataUri(public_path('images/wecar-logo.png'));
        $carImage = $this->imageDataUri(public_path('images/quote-car-pdf.png'));
        $contact = SiteSetting::get('contact_info', []);

        return Pdf::setOption([
            'defaultFont' => 'DejaVu Sans',
            'isRemoteEnabled' => false,
        ])
            ->loadView('pdf.financing-quote', [
                'quote' => $quote,
                'logo' => $logo,
                'carImage' => $carImage,
                'contactWhatsapp' => $contact['whatsapp'] ?? '81 3554 4194',
                'contactEmail' => $contact['email'] ?? 'creditos@wecar.mx',
            ])
            ->setPaper('a4');
    }

    private function imageDataUri(string $path): ?string
    {
        if (! is_file($path)) {
            return null;
        }

        $mime = mime_content_type($path) ?: 'image/png';

        return 'data:'.$mime.';base64,'.base64_encode((string) file_get_contents($path));
    }
}

<?php

namespace App\Commands;

use App\Services\QuoteDocumentService;
use App\Services\QuoteFolderService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Database;
use DomainException;

/**
 * Moves quote PDFs that were generated before the private store existed.
 *
 * Until this release a generated quote was written into `public/uploads`, where
 * anyone holding the link could read the customer's name, prices and the claim
 * number. New PDFs go straight into the private folder-file store, and a quote
 * opened in the app migrates itself on first read; this command does the same
 * for every quote at once, so no readable copy is left in the web root.
 *
 *   php spark quotes:secure-pdfs
 */
class SecureQuotePdfs extends BaseCommand
{
    protected $group       = 'Quotes';
    protected $name        = 'quotes:secure-pdfs';
    protected $description = 'Move generated quote PDFs out of the public web root into the private store and file them in their folder';
    protected $usage       = 'quotes:secure-pdfs';

    public function run(array $params)
    {
        $db = Database::connect();
        $service = new QuoteFolderService($db);

        $quotes = $db->table('quotes')
            ->select('id, uuid, folder_uuid, user_id, organization_id, quote_number, last_pdf_path')
            ->get()
            ->getResultArray();

        $moved = 0;
        $alreadyPrivate = 0;
        $withoutPdf = 0;

        foreach ($quotes as $quote) {
            foreach (QuoteDocumentService::QUOTE_MODES as $mode) {
                if (is_file($service->storedPdfPath($quote, $mode))) {
                    $alreadyPrivate++;
                    continue;
                }

                try {
                    $service->readablePdfPath($quote, $mode);
                    $moved++;
                } catch (DomainException) {
                    $withoutPdf++;
                }
            }
        }

        CLI::write('Quotes checked: ' . count($quotes), 'green');
        CLI::write('PDFs moved out of the web root: ' . $moved, 'green');
        CLI::write('PDFs already stored privately: ' . $alreadyPrivate);
        CLI::write('Documents without a generated PDF: ' . $withoutPdf);

        return EXIT_SUCCESS;
    }
}

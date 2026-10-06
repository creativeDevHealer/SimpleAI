<?php

namespace App\Commands;

use App\Services\QuoteAttachmentService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Database;
use DomainException;

/**
 * Moves quote attachments that were collected before the private store existed.
 *
 * Until this release every photo of a property, every frame pulled out of a
 * walk-through video and every page of an architect's plan was written into
 * `public/uploads/quotes/{org}/{quote}/attachments`, where anybody holding the
 * link could read it. New files go straight into the private store, and a quote
 * opened in the app migrates its own files on first read; this command does the
 * same for every attachment at once, so no readable copy is left in the web root.
 *
 *   php spark quotes:secure-attachments
 */
class SecureQuoteAttachments extends BaseCommand
{
    protected $group       = 'Quotes';
    protected $name        = 'quotes:secure-attachments';
    protected $description = 'Move quote photos, video frames and plan pages out of the public web root into the private store';
    protected $usage       = 'quotes:secure-attachments';

    public function run(array $params)
    {
        $db      = Database::connect();
        $service = new QuoteAttachmentService();

        $attachments = $db->table('quote_attachments')
            ->select('quote_attachments.id, quote_attachments.uuid, quote_attachments.quote_id, quote_attachments.kind, quote_attachments.path')
            ->orderBy('quote_attachments.id', 'ASC')
            ->get()
            ->getResultArray();

        $moved          = 0;
        $alreadyPrivate = 0;
        $missing        = 0;

        foreach ($attachments as $attachment) {
            if ($service->isStoredPrivately($attachment)) {
                $alreadyPrivate++;
                continue;
            }

            try {
                $service->readablePath($attachment);
                $moved++;
            } catch (DomainException) {
                $missing++;
                CLI::write('  no file for attachment ' . $attachment['uuid'] . ' (' . $attachment['path'] . ')', 'yellow');
            }
        }

        CLI::write('Attachments checked: ' . count($attachments), 'green');
        CLI::write('Files moved out of the web root: ' . $moved, 'green');
        CLI::write('Files already stored privately: ' . $alreadyPrivate);
        CLI::write('Rows with no readable file: ' . $missing);

        $base = FCPATH . QuoteAttachmentService::LEGACY_PREFIX . '*/*/attachments/';
        $left = array_values(array_filter(
            array_merge(glob($base . '*') ?: [], glob($base . '*/*') ?: []),
            'is_file'
        ));
        if ($left !== []) {
            CLI::write('Still readable from the web root: ' . count($left), 'red');
            foreach ($left as $path) {
                CLI::write('  ' . $path, 'red');
            }
        }

        return EXIT_SUCCESS;
    }
}

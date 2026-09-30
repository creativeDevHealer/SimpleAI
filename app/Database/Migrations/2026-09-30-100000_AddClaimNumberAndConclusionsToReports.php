<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Adds the two report fields the client asked for in feedback round 1:
 * a claim number, and a conclusions section.
 *
 * Quotes and invoices already carry `claim_number` (see CreateQuotesTables and
 * CreateCustomerInvoicesTables), so the column is defined the same way here to
 * keep the value interchangeable between a report and a quote for the same claim.
 */
class AddClaimNumberAndConclusionsToReports extends Migration
{
    public function up()
    {
        $this->forge->addColumn('reports', [
            'claim_number' => [
                'type'       => 'VARCHAR',
                'constraint' => 80,
                'null'       => true,
                'default'    => null,
                'after'      => 'client_name',
            ],
            'conclusions' => [
                'type'    => 'TEXT',
                'null'    => true,
                'default' => null,
                'after'   => 'notes',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('reports', ['claim_number', 'conclusions']);
    }
}

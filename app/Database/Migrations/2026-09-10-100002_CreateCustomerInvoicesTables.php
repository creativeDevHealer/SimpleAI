<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Customer invoices (simpleai.pdf, screen 3.5).
 *
 * These are invoices a contractor sends to *their* client. They are unrelated
 * to `payment_invoice`, which holds CardCom receipts for SimpleAI subscriptions.
 */
class CreateCustomerInvoicesTables extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'              => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'uuid'            => ['type' => 'VARCHAR', 'constraint' => 36],
            'user_id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'organization_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'quote_id'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'invoice_number'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'status'          => ['type' => 'ENUM', 'constraint' => ['draft', 'issued', 'sent', 'paid', 'cancelled'], 'default' => 'draft'],
            'locale'          => ['type' => 'VARCHAR', 'constraint' => 5, 'default' => 'en'],
            'title'           => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'client_name'     => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'client_address'  => ['type' => 'TEXT', 'null' => true],
            'client_zip'      => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
            'client_phone'    => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => true],
            'client_email'    => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => true],
            'claim_number'    => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true],
            'invoice_date'    => ['type' => 'DATE', 'null' => true],
            'due_date'        => ['type' => 'DATE', 'null' => true],
            'currency'        => ['type' => 'VARCHAR', 'constraint' => 3, 'default' => 'USD'],
            'tax_label'       => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'tax_rate'        => ['type' => 'DECIMAL', 'constraint' => '6,3', 'default' => 0],
            'subtotal'        => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
            'tax_amount'      => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
            'total'           => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
            'notes'           => ['type' => 'TEXT', 'null' => true], // printed on the invoice
            'internal_notes'  => ['type' => 'TEXT', 'null' => true], // never printed or shared
            'issued_at'       => ['type' => 'DATETIME', 'null' => true],
            'sent_at'         => ['type' => 'DATETIME', 'null' => true],
            'paid_at'         => ['type' => 'DATETIME', 'null' => true],
            'cancelled_at'    => ['type' => 'DATETIME', 'null' => true],
            'cancel_reason'   => ['type' => 'TEXT', 'null' => true],
            'share_token'     => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
            'last_pdf_path'   => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_at'      => ['type' => 'DATETIME', 'null' => true],
            'updated_at'      => ['type' => 'DATETIME', 'null' => true],
            'deleted_at'      => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('uuid');
        $this->forge->addUniqueKey('share_token');
        $this->forge->addKey('user_id');
        $this->forge->addKey(['organization_id', 'invoice_number']);
        $this->forge->addKey('quote_id');
        $this->forge->createTable('customer_invoices', true);

        $this->forge->addField([
            'id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'invoice_id'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'name'         => ['type' => 'VARCHAR', 'constraint' => 255],
            'description'  => ['type' => 'TEXT', 'null' => true],
            'qty'          => ['type' => 'DECIMAL', 'constraint' => '14,4', 'default' => 1],
            'unit'         => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => 'EA'],
            'unit_price'   => ['type' => 'DECIMAL', 'constraint' => '12,2', 'default' => 0],
            'discount_pct' => ['type' => 'DECIMAL', 'constraint' => '6,2', 'default' => 0],
            'line_total'   => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0],
            'sort_order'   => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'created_at'   => ['type' => 'DATETIME', 'null' => true],
            'updated_at'   => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('invoice_id');
        $this->forge->createTable('customer_invoice_items', true);
    }

    public function down()
    {
        $this->forge->dropTable('customer_invoice_items', true);
        $this->forge->dropTable('customer_invoices', true);
    }
}

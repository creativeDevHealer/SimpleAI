<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddMissingColumnsToSubscriptions extends Migration
{
    public function up()
    {
        $fields = [];

        // Add user_id if not exists
        if (!$this->db->fieldExists('user_id', 'subscriptions')) {
            $fields['user_id'] = [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
                'after'      => 'organization_id',
            ];
        }

        // Add amount if not exists
        if (!$this->db->fieldExists('amount', 'subscriptions')) {
            $fields['amount'] = [
                'type'       => 'DECIMAL',
                'constraint' => '10,2',
                'null'       => true,
                'default'    => '0.00',
                'after'      => 'billing_cycle',
            ];
        }

        // Add currency if not exists
        if (!$this->db->fieldExists('currency', 'subscriptions')) {
            $fields['currency'] = [
                'type'       => 'VARCHAR',
                'constraint' => 3,
                'null'       => true,
                'default'    => 'ILS',
                'after'      => 'amount',
            ];
        }

        // Add last_billing_date if not exists
        if (!$this->db->fieldExists('last_billing_date', 'subscriptions')) {
            $fields['last_billing_date'] = [
                'type' => 'DATETIME',
                'null' => true,
                'after' => 'started_at',
            ];
        }

        // Add cancellation_reason if not exists
        if (!$this->db->fieldExists('cancellation_reason', 'subscriptions')) {
            $fields['cancellation_reason'] = [
                'type' => 'TEXT',
                'null' => true,
                'after' => 'cancelled_at',
            ];
        }

        if (!empty($fields)) {
            $this->forge->addColumn('subscriptions', $fields);
        }

        // Add 'completed' to status enum if not already there
        $this->db->query(
            "ALTER TABLE subscriptions MODIFY COLUMN status ENUM('active','cancelled','expired','payment_failed','non_renewing','completed') NOT NULL DEFAULT 'active'"
        );
    }

    public function down()
    {
        $toDrop = [];

        foreach (['user_id', 'amount', 'currency', 'last_billing_date', 'cancellation_reason'] as $col) {
            if ($this->db->fieldExists($col, 'subscriptions')) {
                $toDrop[] = $col;
            }
        }

        if (!empty($toDrop)) {
            $this->forge->dropColumn('subscriptions', $toDrop);
        }

        $this->db->query(
            "ALTER TABLE subscriptions MODIFY COLUMN status ENUM('active','cancelled','expired','payment_failed','non_renewing') NOT NULL DEFAULT 'active'"
        );
    }
}

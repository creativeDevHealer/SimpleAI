<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddOrganizationIdToResponseReports extends Migration
{
    public function up()
    {
        $this->forge->addColumn('response_reports', [
            'organization_id' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
                'default'    => null,
                'after'      => 'user_id',
            ],
        ]);

        $this->db->query('CREATE INDEX idx_response_reports_organization_id ON response_reports (organization_id)');

        // Backfill organization_id from the owning user's organization.
        $this->db->query(
            'UPDATE response_reports rr
             JOIN users u ON u.id = rr.user_id
             SET rr.organization_id = u.organization_id
             WHERE rr.organization_id IS NULL'
        );
    }

    public function down()
    {
        $this->forge->dropColumn('response_reports', 'organization_id');
    }
}

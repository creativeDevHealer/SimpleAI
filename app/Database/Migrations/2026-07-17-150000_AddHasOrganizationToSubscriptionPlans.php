<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Adds a boolean `has_organization` flag to subscription_plans.
 *
 * When this column is 1 the plan grants access to the full "ניהול ארגון"
 * feature-set: employee management, custom roles, and org profile editing.
 * All other plans keep the default 0 (no org management tab shown/permitted).
 * Currently only the "expert" plan should have this enabled.
 */
class AddHasOrganizationToSubscriptionPlans extends Migration
{
    public function up()
    {
        if (! $this->db->fieldExists('has_organization', 'subscription_plans')) {
            $this->forge->addColumn('subscription_plans', [
                'has_organization' => [
                    'type'       => 'TINYINT',
                    'constraint' => 1,
                    'unsigned'   => true,
                    'null'       => false,
                    'default'    => 0,
                    'after'      => 'max_employees',
                ],
            ]);
        }

        // Only the Expert plan gets the organization feature.
        $this->db->table('subscription_plans')
            ->where('slug', 'expert')
            ->update(['has_organization' => 1]);
    }

    public function down()
    {
        if ($this->db->fieldExists('has_organization', 'subscription_plans')) {
            $this->forge->dropColumn('subscription_plans', 'has_organization');
        }
    }
}

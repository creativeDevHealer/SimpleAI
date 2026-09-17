<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Adds a per-plan employee seat allowance to subscription_plans.
 *
 * `max_employees` = how many employees (in addition to the organization owner)
 * an organization on this plan may add. 0 = the plan does not include employee
 * management at all. Per product decision, only the "expert" (מומחה) plan grants
 * seats (15); every other plan stays at 0.
 */
class AddMaxEmployeesToSubscriptionPlans extends Migration
{
    public function up()
    {
        if (! $this->db->fieldExists('max_employees', 'subscription_plans')) {
            $this->forge->addColumn('subscription_plans', [
                'max_employees' => [
                    'type'       => 'INT',
                    'constraint' => 11,
                    'unsigned'   => true,
                    'null'       => false,
                    'default'    => 0,
                    'after'      => 'monthly_pdf_limit',
                ],
            ]);
        }

        // Only the Expert plan gets employee seats; all others remain 0.
        $this->db->table('subscription_plans')
            ->where('slug', 'expert')
            ->update(['max_employees' => 15]);
    }

    public function down()
    {
        if ($this->db->fieldExists('max_employees', 'subscription_plans')) {
            $this->forge->dropColumn('subscription_plans', 'max_employees');
        }
    }
}

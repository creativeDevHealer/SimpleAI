<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use Ramsey\Uuid\Uuid;

/**
 * Gives a fresh install the two plans the code looks up by slug.
 *
 * SubscriptionService::getOrganizationPlan() fetches the 'expert' plan for an
 * organization with free access, and SubscriptionPlanModel::getBySlug() only
 * returns active rows — so on the production database, which was created
 * empty, every such call logged "Expert plan not found for free organization
 * access" and the subscriptions screen had nothing to show.
 *
 * These are the plans as they already exist on the development database, not
 * the new Essential/Pro/Team pricing: that model needs columns this table does
 * not have (AI-project quotas, trial length, overage) and sign-off on the
 * figures, so it is deliberately left for its own change.
 *
 * Seeds only when the table is empty, so an environment that already has
 * plans — or has had its prices edited — is never touched.
 */
class SeedBaseSubscriptionPlans extends Migration
{
    public function up()
    {
        $table = $this->db->table('subscription_plans');

        if ((int) $table->countAllResults() > 0) {
            return;
        }

        $now = date('Y-m-d H:i:s');

        $table->insertBatch([
            [
                'uuid'              => Uuid::uuid4()->toString(),
                'name'              => 'חינם',
                'name_en'           => 'Free',
                'slug'              => 'free',
                'monthly_pdf_limit' => 3,
                'max_employees'     => 1,
                'has_organization'  => 0,
                'price_monthly'     => 0,
                'price_yearly'      => 0,
                'features'          => '[]',
                'is_active'         => 1,
                'sort_order'        => 0,
                'created_at'        => $now,
                'updated_at'        => $now,
            ],
            [
                'uuid'              => Uuid::uuid4()->toString(),
                'name'              => 'מומחה',
                'name_en'           => 'Expert',
                'slug'              => 'expert',
                'monthly_pdf_limit' => 100,
                'max_employees'     => 15,
                'has_organization'  => 1,
                'price_monthly'     => 199,
                'price_yearly'      => 1990,
                'features'          => '[]',
                'is_active'         => 1,
                'sort_order'        => 1,
                'created_at'        => $now,
                'updated_at'        => $now,
            ],
        ]);
    }

    public function down()
    {
        $this->db->table('subscription_plans')
            ->whereIn('slug', ['free', 'expert'])
            ->delete();
    }
}

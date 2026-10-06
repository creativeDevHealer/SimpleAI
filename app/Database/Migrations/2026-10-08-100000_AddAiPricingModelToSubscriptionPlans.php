<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Gives subscription_plans the shape the client's AI pricing model needs.
 *
 * Until now a plan could only say "this many PDFs a month, this many employees,
 * this much a month". The new model prices the product on AI processing instead:
 * every paid tier gets the same manual capabilities and unlimited defect
 * reports, and the tiers differ only in how many AI projects they include and
 * how many creator users they carry. None of that could be expressed, so the
 * figures would have had to live in code — which the client explicitly ruled
 * out: prices, quotas, add-ons and capabilities have to be editable in
 * management.
 *
 * Column vs `features` JSON
 * -------------------------
 * A column is used for every single-valued number or flag that management edits
 * in a typed field and that quota enforcement will later have to compare or sum
 * in SQL (a quota, a seat count, an overage price, a per-project cap, a trial
 * length). `features` keeps doing its existing job — the bilingual marketing
 * bullet list rendered on the plan card and edited in the admin Features tab —
 * and the open-ended machine-readable sets move into the new `capabilities`
 * JSON: the capability map, the list of actions that must not consume quota and
 * the usage-notification thresholds. Those are variable-length, never compared
 * in SQL, and the client wants to be able to add to them without a migration.
 *
 * Conventions worth knowing before reading a row
 * ----------------------------------------------
 * - `ai_projects_included`: exact monthly allowance. 0 = none included (buy as
 *   needed), -1 = unlimited. It is signed for exactly that reason.
 * - `included_users` is the client's "creator users" figure, counting the
 *   organization owner. The pre-existing `max_employees` counts seats *besides*
 *   the owner and still drives seat enforcement, so the seed keeps it at
 *   `included_users - 1` and this migration does not touch its meaning.
 * - `currency` defaults to ILS because every row that exists today was priced
 *   in shekels; the new tiers are seeded as USD explicitly. Nothing is
 *   back-filled, so no existing price changes meaning.
 * - `is_listed` controls whether a plan is offered on the subscriptions screen.
 *   The legacy `free`/`expert` rows are de-listed here so the pricing page shows
 *   the client's four tiers only — they stay `is_active = 1` because
 *   SubscriptionService looks them up by slug and getBySlug() filters on it.
 *
 * Nothing here enforces anything: metering AI usage and blocking on quota is a
 * later change.
 */
class AddAiPricingModelToSubscriptionPlans extends Migration
{
    /**
     * Column name => definition. Kept in one place so up() and down() cannot
     * drift apart.
     */
    private function columns(): array
    {
        return [
            // ── Money ────────────────────────────────────────────────────────
            'currency' => [
                'type'       => 'VARCHAR',
                'constraint' => 3,
                'null'       => false,
                'default'    => 'ILS',
                'after'      => 'price_yearly',
            ],

            // ── Seats ────────────────────────────────────────────────────────
            // Creator users included in the tier, owner included.
            'included_users' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => false,
                'default'    => 1,
                'after'      => 'currency',
            ],
            // Monthly price of one creator user beyond `included_users`.
            'user_overage_price_monthly' => [
                'type'       => 'DECIMAL',
                'constraint' => '10,2',
                'null'       => false,
                'default'    => 0,
                'after'      => 'included_users',
            ],

            // ── AI project quota ─────────────────────────────────────────────
            // 0 = none included, -1 = unlimited.
            'ai_projects_included' => [
                'type'       => 'INT',
                'constraint' => 11,
                'null'       => false,
                'default'    => 0,
                'after'      => 'user_overage_price_monthly',
            ],
            // 1 = one pool shared by the whole organization (the Team tier),
            // 0 = the allowance is per creator user.
            'ai_projects_shared' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'null'       => false,
                'default'    => 0,
                'after'      => 'ai_projects_included',
            ],
            // 0 = unused allowance is lost at the end of the month, which is
            // what the client specified; a column so that can be changed.
            'ai_quota_cumulative' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'null'       => false,
                'default'    => 0,
                'after'      => 'ai_projects_shared',
            ],
            // Price of one AI project beyond the allowance. No licence needed.
            'ai_overage_price' => [
                'type'       => 'DECIMAL',
                'constraint' => '10,2',
                'null'       => false,
                'default'    => 0,
                'after'      => 'ai_quota_cumulative',
            ],

            // ── Per-AI-project caps ──────────────────────────────────────────
            // NULL = no cap. Pilot figures: 232 m², 3 pages, 2 passes.
            'ai_max_area_sqm' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
                'default'    => null,
                'after'      => 'ai_overage_price',
            ],
            'ai_max_plan_pages' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
                'default'    => null,
                'after'      => 'ai_max_area_sqm',
            ],
            // Processing passes included per project before it is charged again.
            'ai_processing_passes' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => false,
                'default'    => 1,
                'after'      => 'ai_max_plan_pages',
            ],

            // ── Trial ────────────────────────────────────────────────────────
            // 0 on a paid tier. The clock starts on the first real project.
            'trial_days' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => false,
                'default'    => 0,
                'after'      => 'ai_processing_passes',
            ],
            // Days after the trial ends during which viewing and exporting stay
            // available while creating and processing stop.
            'trial_grace_days' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => false,
                'default'    => 0,
                'after'      => 'trial_days',
            ],
            // Marks the trial tier without hardcoding its slug anywhere.
            'is_trial' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'null'       => false,
                'default'    => 0,
                'after'      => 'trial_grace_days',
            ],

            // ── Presentation ─────────────────────────────────────────────────
            'is_listed' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'null'       => false,
                'default'    => 1,
                'after'      => 'is_trial',
            ],

            // ── Open-ended configuration ─────────────────────────────────────
            // JSON object: capability flags, the actions that must never
            // consume quota, and the usage-notification thresholds.
            'capabilities' => [
                'type'  => 'TEXT',
                'null'  => true,
                'after' => 'is_listed',
            ],
        ];
    }

    public function up()
    {
        $toAdd = [];

        foreach ($this->columns() as $name => $definition) {
            if (! $this->db->fieldExists($name, 'subscription_plans')) {
                $toAdd[$name] = $definition;
            }
        }

        if ($toAdd !== []) {
            $this->forge->addColumn('subscription_plans', $toAdd);
        }

        // Only when `is_listed` is brand new: at that moment no administrator
        // can have expressed a preference yet, so de-listing the two legacy
        // rows is safe. On any later run their current setting is left alone.
        if (array_key_exists('is_listed', $toAdd)) {
            $this->db->table('subscription_plans')
                ->whereIn('slug', ['free', 'expert'])
                ->update(['is_listed' => 0]);
        }
    }

    public function down()
    {
        foreach (array_keys($this->columns()) as $name) {
            if ($this->db->fieldExists($name, 'subscription_plans')) {
                $this->forge->dropColumn('subscription_plans', $name);
            }
        }
    }
}

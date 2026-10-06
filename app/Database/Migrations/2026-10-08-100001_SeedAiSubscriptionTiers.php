<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use Ramsey\Uuid\Uuid;

/**
 * Seeds the client's four pricing tiers: Trial, Essential, Pro and Team.
 *
 * The figures are the client's written spec, in USD, before tax and payment
 * fees. They are seeded rather than hardcoded precisely so that management can
 * change them afterwards — see PlansController and the admin Plans screen.
 *
 * Idempotency
 * -----------
 * Each tier is inserted only when no row with that slug exists, and the check
 * runs through the query builder rather than the model so a soft-deleted row
 * still counts as existing. A second run therefore inserts nothing, a plan an
 * administrator deleted is not resurrected, and — most importantly — a price or
 * quota an administrator has edited since is never written back over. The
 * trade-off is deliberate: once a tier exists this migration will not correct
 * it, because it cannot tell a stale value from an intentional one.
 *
 * It coexists with 2026-10-07-100000_SeedBaseSubscriptionPlans, which seeds the
 * legacy `free` and `expert` rows when the table is empty. Those rows are left
 * exactly as they are: they are priced in shekels, they are looked up by slug by
 * SubscriptionService, and the previous migration de-listed them so they do not
 * appear beside these tiers on the subscriptions screen.
 */
class SeedAiSubscriptionTiers extends Migration
{
    /**
     * Capabilities every tier shares. Everything a paid tier includes beyond AI
     * processing is identical across tiers — that is the point of the model.
     */
    private function baseCapabilities(): array
    {
        return [
            // What every tier can do.
            'unlimited_defect_reports'  => true,
            'report_types'              => ['inspection', 'engineering', 'handover'],
            'manual_drawing_and_quantities' => true,
            'manual_quotes'             => true,
            'invoices'                  => true,
            'document_duplication'      => true,
            'approved_quote_to_invoice' => true,

            // Pilot-stage flag: permission to issue an accounting invoice. Off
            // by default; during the pilot it is granted to a named user, which
            // needs a per-user override that does not exist yet.
            'plus_accounting_invoice'   => false,

            // Raise a notification when usage crosses these percentages of the
            // AI allowance. A list because the client may want more steps.
            'ai_quota_alert_percents'   => [80, 100],

            // Going over the allowance costs money (ai_overage_price); it does
            // not stop the user working.
            'ai_quota_blocks_when_exceeded' => false,

            // Things that must never be billed as an extra AI project.
            'actions_not_counted_as_ai_project' => [
                'manual_edit',
                'duplicate_document',
                'redownload',
                'approved_quote_to_invoice',
                'processing_failure_on_our_side',
            ],
        ];
    }

    /**
     * The bilingual bullet list shown on a plan card. Deliberately free of
     * figures: the numbers live in columns so that editing a column is enough
     * to change what the page says.
     */
    private function includedFeatures(): array
    {
        return [
            ['he' => 'דוחות ליקויים ללא הגבלה (בדיקה, הנדסה, מסירה)', 'en' => 'Unlimited defect reports (inspection, engineering, handover)'],
            ['he' => 'שרטוט וחישוב כמויות ידני',                        'en' => 'Manual drawing and quantity calculation'],
            ['he' => 'הצעות מחיר ידניות',                               'en' => 'Manual quotes'],
            ['he' => 'חשבוניות',                                        'en' => 'Invoices'],
            ['he' => 'שכפול מסמכים',                                    'en' => 'Document duplication'],
            ['he' => 'המרת הצעת מחיר מאושרת לחשבונית',                  'en' => 'Turn an approved quote into an invoice'],
        ];
    }

    /**
     * The four tiers. `included_users` is the client's creator-user figure and
     * counts the owner; `max_employees` is the pre-existing seat column, which
     * counts seats besides the owner, so it is always one less.
     */
    private function tiers(): array
    {
        $base = $this->baseCapabilities();

        return [
            [
                'name'                       => 'ניסיון',
                'name_en'                    => 'Trial',
                'slug'                       => 'trial',
                'price_monthly'              => 0,
                'price_yearly'               => 0,
                'currency'                   => 'USD',
                'monthly_pdf_limit'          => 0, // 0 = unlimited, per PdfQuotaService
                'included_users'             => 2,
                'max_employees'              => 1,
                'has_organization'           => 1,
                'user_overage_price_monthly' => 0, // no automatic charge during the trial
                'ai_projects_included'       => 2, // 2 in total, not per month
                'ai_projects_shared'         => 1,
                'ai_quota_cumulative'        => 0,
                'ai_overage_price'           => 0,
                'trial_days'                 => 14,
                'trial_grace_days'           => 90,
                'is_trial'                   => 1,
                'sort_order'                 => 10,
                'features'                   => [
                    ['he' => 'תקופת ניסיון של 14 יום, בלי כרטיס אשראי',          'en' => '14-day trial, no credit card'],
                    ['he' => '2 פרויקטי AI מתוך עד 3 פרויקטים אמיתיים',          'en' => '2 AI projects out of up to 3 real projects'],
                    ['he' => 'בתום התקופה: צפייה וייצוא נשארים זמינים 90 יום',  'en' => 'When it ends, viewing and exporting stay available for 90 days'],
                ],
                'capabilities'               => array_merge($base, [
                    'trial_starts_on_first_real_project' => true,
                    'trial_requires_credit_card'         => false,
                    'trial_auto_charge'                  => false,
                    'trial_max_real_projects'            => 3,
                    'trial_ai_projects_are_total'        => true,
                    'trial_end_stops_create_and_process' => true,
                    'trial_end_keeps_view_and_export'    => true,
                ]),
            ],
            [
                'name'                       => 'בסיסית',
                'name_en'                    => 'Essential',
                'slug'                       => 'essential',
                'price_monthly'              => 79,
                'price_yearly'               => 790,
                'currency'                   => 'USD',
                'monthly_pdf_limit'          => 0,
                'included_users'             => 1,
                'max_employees'              => 0,
                'has_organization'           => 0,
                'user_overage_price_monthly' => 49,
                'ai_projects_included'       => 0, // none included; buy as needed
                'ai_projects_shared'         => 0,
                'ai_quota_cumulative'        => 0,
                'ai_overage_price'           => 15,
                'trial_days'                 => 0,
                'trial_grace_days'           => 0,
                'is_trial'                   => 0,
                'sort_order'                 => 20,
                'features'                   => $this->includedFeatures(),
                'capabilities'               => $base,
            ],
            [
                'name'                       => 'מקצועית',
                'name_en'                    => 'Pro',
                'slug'                       => 'pro',
                'price_monthly'              => 179,
                'price_yearly'               => 1790,
                'currency'                   => 'USD',
                'monthly_pdf_limit'          => 0,
                'included_users'             => 1,
                'max_employees'              => 0,
                'has_organization'           => 0,
                'user_overage_price_monthly' => 49,
                'ai_projects_included'       => 10,
                'ai_projects_shared'         => 0,
                'ai_quota_cumulative'        => 0,
                'ai_overage_price'           => 15,
                'trial_days'                 => 0,
                'trial_grace_days'           => 0,
                'is_trial'                   => 0,
                'sort_order'                 => 30,
                'features'                   => $this->includedFeatures(),
                'capabilities'               => $base,
            ],
            [
                'name'                       => 'צוות',
                'name_en'                    => 'Team',
                'slug'                       => 'team',
                'price_monthly'              => 399,
                'price_yearly'               => 3990,
                'currency'                   => 'USD',
                'monthly_pdf_limit'          => 0,
                'included_users'             => 5,
                'max_employees'              => 4,
                'has_organization'           => 1,
                'user_overage_price_monthly' => 49,
                'ai_projects_included'       => 30,
                'ai_projects_shared'         => 1, // shared across the team
                'ai_quota_cumulative'        => 0,
                'ai_overage_price'           => 15,
                'trial_days'                 => 0,
                'trial_grace_days'           => 0,
                'is_trial'                   => 0,
                'sort_order'                 => 40,
                'features'                   => $this->includedFeatures(),
                'capabilities'               => $base,
            ],
        ];
    }

    public function up()
    {
        $now = date('Y-m-d H:i:s');

        // Pilot caps on a single AI project, shared by every tier that does AI
        // processing: up to 2,500 sq ft (~232 m²), up to 3 PDF plan pages, and
        // two processing passes before the project is charged again.
        $aiCaps = [
            'ai_max_area_sqm'      => 232,
            'ai_max_plan_pages'    => 3,
            'ai_processing_passes' => 2,
        ];

        foreach ($this->tiers() as $tier) {
            $alreadyThere = (int) $this->db->table('subscription_plans')
                ->where('slug', $tier['slug'])
                ->countAllResults();

            if ($alreadyThere > 0) {
                continue;
            }

            $row = array_merge($tier, $aiCaps, [
                'uuid'         => Uuid::uuid4()->toString(),
                'features'     => json_encode($tier['features'], JSON_UNESCAPED_UNICODE),
                'capabilities' => json_encode($tier['capabilities'], JSON_UNESCAPED_UNICODE),
                'is_active'    => 1,
                'is_listed'    => 1,
                'created_at'   => $now,
                'updated_at'   => $now,
            ]);

            $this->db->table('subscription_plans')->insert($row);
        }
    }

    public function down()
    {
        $this->db->table('subscription_plans')
            ->whereIn('slug', ['trial', 'essential', 'pro', 'team'])
            ->delete();
    }
}

<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddCouponFieldsToSubscriptions extends Migration
{
    public function up()
    {
        // 'amount' column already exists in subscriptions table - only add missing columns
        $this->forge->addColumn('subscriptions', [
            'coupon_id' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
                'after'      => 'plan_id',
            ],
            'original_amount' => [
                'type'       => 'DECIMAL',
                'constraint' => '10,2',
                'null'       => true,
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('subscriptions', 'coupon_id');
        $this->forge->dropColumn('subscriptions', 'original_amount');
    }
}

<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddCouponColumnsToPayments extends Migration
{
    public function up()
    {
        $this->forge->addColumn('payments', [
            'coupon_id' => [
                'type'       => 'INT',
                'constraint' => 10,
                'unsigned'   => true,
                'null'       => true,
                'default'    => null,
                'after'      => 'payment_method',
            ],
            'original_amount' => [
                'type'       => 'DECIMAL',
                'constraint' => '10,2',
                'null'       => true,
                'default'    => null,
                'after'      => 'coupon_id',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('payments', ['coupon_id', 'original_amount']);
    }
}

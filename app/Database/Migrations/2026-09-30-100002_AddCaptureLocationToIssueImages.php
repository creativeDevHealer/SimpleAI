<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Stores where and when a photo was taken, for the "location on the image"
 * overlay the client asked for in feedback round 1.
 *
 * The coordinates are captured on the device at the moment the photo is taken:
 * the upload pipeline re-encodes images through a canvas, which strips EXIF,
 * so the camera's own GPS metadata never survives the trip to the server.
 * All three columns are nullable — location permission is optional, and every
 * photo taken before this change has none.
 */
class AddCaptureLocationToIssueImages extends Migration
{
    public function up()
    {
        $this->forge->addColumn('issue_images', [
            'captured_lat' => [
                'type'       => 'DECIMAL',
                'constraint' => '10,7',
                'null'       => true,
                'default'    => null,
                'after'      => 'caption',
            ],
            'captured_lng' => [
                'type'       => 'DECIMAL',
                'constraint' => '10,7',
                'null'       => true,
                'default'    => null,
                'after'      => 'captured_lat',
            ],
            'captured_at' => [
                'type'    => 'DATETIME',
                'null'    => true,
                'default' => null,
                'after'   => 'captured_lng',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('issue_images', ['captured_lat', 'captured_lng', 'captured_at']);
    }
}

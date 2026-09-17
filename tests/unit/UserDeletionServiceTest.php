<?php

use App\Services\UserDeletionService;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

final class UserDeletionServiceTest extends CIUnitTestCase
{
    private BaseConnection $testDb;
    private UserDeletionService $service;

    protected function setUp(): void
    {
        parent::setUp();

        if (!class_exists(SQLite3::class)) {
            $this->markTestSkipped('The SQLite3 PHP extension is required for deletion service tests.');
        }

        $config = new Database();
        $settings = $config->tests;
        $settings['DBPrefix'] = '';
        $this->testDb = Database::connect($settings, false);
        $this->createSchema();
        $this->service = new UserDeletionService($this->testDb);
    }

    protected function tearDown(): void
    {
        $this->testDb->close();
        parent::tearDown();
    }

    public function testSoftDeleteBlocksUserAndReportsButRetainsInvoiceHistory(): void
    {
        $this->insertUser(1, 10);
        $this->testDb->table('organizations')->insert(['id' => 10, 'owner_id' => 1]);
        $this->testDb->table('reports')->insert(['id' => 100, 'user_id' => 1, 'organization_id' => 10]);
        $this->testDb->table('payment_invoice')->insert(['id' => 200, 'user_id' => 1, 'organization_id' => 10]);
        $this->testDb->table('user_refresh_tokens')->insert(['id' => 300, 'user_id' => 1]);

        $result = $this->service->delete(1, 'soft');

        $user = $this->testDb->table('users')->where('id', 1)->get()->getRowArray();
        $report = $this->testDb->table('reports')->where('id', 100)->get()->getRowArray();
        $organization = $this->testDb->table('organizations')->where('id', 10)->get()->getRowArray();
        $this->assertSame('soft', $result['mode']);
        $this->assertSame('blocked', $user['status']);
        $this->assertNotEmpty($user['deleted_at']);
        $this->assertNotEmpty($report['deleted_at']);
        $this->assertNotEmpty($organization['deleted_at']);
        $this->assertSame(1, $this->testDb->table('payment_invoice')->countAllResults());
        $this->assertSame(0, $this->testDb->table('user_refresh_tokens')->countAllResults());
    }

    public function testHardDeleteRemovesReportChildrenAndUserFinancialRows(): void
    {
        $this->insertUser(1, 10);
        $this->testDb->table('organizations')->insert(['id' => 10, 'owner_id' => 1]);
        $this->testDb->table('reports')->insert(['id' => 100, 'user_id' => 1, 'organization_id' => 10]);
        $this->testDb->table('report_issues')->insert(['id' => 110, 'report_id' => 100]);
        $this->testDb->table('issue_images')->insert(['id' => 120, 'issue_id' => 110]);
        $this->testDb->table('issue_defects')->insert(['id' => 130, 'issue_id' => 110]);
        $this->testDb->table('payment_invoice')->insert(['id' => 200, 'user_id' => 1, 'organization_id' => 10]);

        $result = $this->service->delete(1, 'hard');

        $this->assertSame('hard', $result['mode']);
        foreach (['users', 'organizations', 'reports', 'report_issues', 'issue_images', 'issue_defects', 'payment_invoice'] as $table) {
            $this->assertSame(0, $this->testDb->table($table)->countAllResults(), $table . ' was not emptied');
        }
    }

    public function testHardDeleteTransfersSharedOrganizationOwnership(): void
    {
        $this->insertUser(1, 10);
        $this->insertUser(2, 10);
        $this->testDb->table('organizations')->insert(['id' => 10, 'owner_id' => 1]);
        $this->testDb->table('payment_invoice')->insert(['id' => 200, 'user_id' => 1, 'organization_id' => 10]);
        $this->testDb->table('payment_invoice')->insert(['id' => 201, 'user_id' => 2, 'organization_id' => 10]);

        $this->service->delete(1, 'hard', 2);

        $organization = $this->testDb->table('organizations')->where('id', 10)->get()->getRowArray();
        $this->assertSame(2, (int) $organization['owner_id']);
        $this->assertSame(1, $this->testDb->table('users')->countAllResults());
        $this->assertSame(2, $this->testDb->table('payment_invoice')->countAllResults());
        $deletedUserInvoice = $this->testDb->table('payment_invoice')->where('id', 200)->get()->getRowArray();
        $this->assertNull($deletedUserInvoice['user_id']);
    }

    private function insertUser(int $id, int $organizationId): void
    {
        $this->testDb->table('users')->insert([
            'id'               => $id,
            'organization_id'  => $organizationId,
            'email'            => "user{$id}@example.com",
            'role'             => 'supplier',
            'status'           => 'active',
            'profile_image_url' => null,
        ]);
    }

    private function createSchema(): void
    {
        $queries = [
            'CREATE TABLE users (id INTEGER PRIMARY KEY, organization_id INTEGER, email TEXT, role TEXT, status TEXT, profile_image_url TEXT, deleted_at TEXT, updated_at TEXT)',
            'CREATE TABLE organizations (id INTEGER PRIMARY KEY, owner_id INTEGER, logo TEXT, deleted_at TEXT, updated_at TEXT)',
            'CREATE TABLE reports (id INTEGER PRIMARY KEY, user_id INTEGER, organization_id INTEGER, deleted_at TEXT, updated_at TEXT)',
            'CREATE TABLE report_issues (id INTEGER PRIMARY KEY, report_id INTEGER)',
            'CREATE TABLE issue_images (id INTEGER PRIMARY KEY, issue_id INTEGER, image_path TEXT, original_path TEXT)',
            'CREATE TABLE issue_defects (id INTEGER PRIMARY KEY, issue_id INTEGER)',
            'CREATE TABLE issue_standards (id INTEGER PRIMARY KEY, issue_id INTEGER)',
            'CREATE TABLE report_categories (id INTEGER PRIMARY KEY, report_id INTEGER)',
            'CREATE TABLE payment_invoice (id INTEGER PRIMARY KEY, user_id INTEGER, organization_id INTEGER)',
            'CREATE TABLE user_refresh_tokens (id INTEGER PRIMARY KEY, user_id INTEGER)',
        ];

        foreach ($queries as $query) {
            $this->testDb->query($query);
        }
    }
}
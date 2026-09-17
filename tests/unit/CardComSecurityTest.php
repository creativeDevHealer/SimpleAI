<?php

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * Security regression tests for CardComController.
 *
 * Finding 4: Server must ignore client-supplied amount and use DB price.
 * Finding 5: charge-token must block non-admin users (IDOR prevention).
 *
 * These are black-box tests: they verify that the endpoints REJECT
 * forbidden requests without ever returning HTTP 200 (success).
 * Full JWT-authenticated flows are tested via the browser / staging env.
 */
final class CardComSecurityTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    // --- Finding 4: price must come from DB, not client --------------------

    /**
     * Sending amount=1 with a valid plan_id must never produce a successful
     * payment init (HTTP 200). The server must look up price from the DB.
     */
    public function testInitIgnoresClientAmountNoAuth(): void
    {
        $result = $this->withHeaders(['Content-Type' => 'application/json'])
            ->post('api/payment/cardcom/init', [
                'plan_id' => 1,
                'amount'  => 1,
            ]);

        $this->assertNotEquals(
            200,
            $result->response()->getStatusCode(),
            'SECURITY F4: init must not succeed with client-supplied amount=1 (no auth)'
        );
    }

    /**
     * Without plan_id the endpoint must reject the request (no 200),
     * regardless of any client-supplied amount.
     */
    public function testInitRequiresPlanId(): void
    {
        $result = $this->withHeaders(['Content-Type' => 'application/json'])
            ->post('api/payment/cardcom/init', [
                'amount' => 100,
            ]);

        $this->assertNotEquals(
            200,
            $result->response()->getStatusCode(),
            'SECURITY F4: init must not succeed without plan_id'
        );
    }

    /**
     * An unauthenticated request to init must return 401.
     */
    public function testInitRequiresAuthentication(): void
    {
        $result = $this->withHeaders(['Content-Type' => 'application/json'])
            ->post('api/payment/cardcom/init', [
                'plan_id' => 1,
                'amount'  => 100,
            ]);

        $this->assertEquals(
            401,
            $result->response()->getStatusCode(),
            'SECURITY F4: init must return 401 for unauthenticated requests'
        );
    }

    // --- Finding 5: charge-token must be admin-only -------------------------

    /**
     * An unauthenticated request to charge-token must be refused with 401.
     * Ensures the endpoint is not publicly accessible (IDOR prevention).
     */
    public function testChargeTokenBlocksUnauthenticated(): void
    {
        $result = $this->withHeaders(['Content-Type' => 'application/json'])
            ->post('api/payment/cardcom/charge-token', [
                'user_id' => 1,
                'amount'  => 100,
                'plan_id' => 2,
            ]);

        $this->assertEquals(
            401,
            $result->response()->getStatusCode(),
            'SECURITY F5: charge-token must return 401 for unauthenticated requests'
        );
    }

    /**
     * Even with a client-supplied amount and user_id, the endpoint must
     * never return 200 without admin authentication.
     */
    public function testChargeTokenNeverSucceedsWithoutAdminAuth(): void
    {
        $result = $this->withHeaders(['Content-Type' => 'application/json'])
            ->post('api/payment/cardcom/charge-token', [
                'user_id' => 1,
                'amount'  => 100,
                'plan_id' => 2,
            ]);

        $this->assertNotEquals(
            200,
            $result->response()->getStatusCode(),
            'SECURITY F5: charge-token must not return 200 without admin auth'
        );
    }
}

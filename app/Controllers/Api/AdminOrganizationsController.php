<?php

namespace App\Controllers\Api;

use App\Models\OrganizationModel;
use App\Services\SubscriptionService;

class AdminOrganizationsController extends BaseApiController
{
    private const REPORT_BORDER_COLORS = ['blue', 'red'];

    protected OrganizationModel $organizationModel;
    protected SubscriptionService $subscriptionService;

    public function initController($request, $response, $logger)
    {
        parent::initController($request, $response, $logger);
        $this->organizationModel = new OrganizationModel();
        $this->subscriptionService = new SubscriptionService();
    }

    public function index()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();
        if (!$this->authorizeAdmin($user)) return $this->respondForbidden();

        $organizations = $this->organizationModel
            ->select('organizations.id, organizations.name, organizations.owner_id, organizations.invoice_name, organizations.is_active, organizations.report_border_color, organizations.created_at')
            ->orderBy('organizations.created_at', 'DESC')
            ->findAll();

        $db = \Config\Database::connect();
        foreach ($organizations as &$organization) {
            $organizationId = (int) $organization['id'];
            $owner = $db->table('users')
                ->select('id, first_name, last_name, email')
                ->where('id', (int) ($organization['owner_id'] ?? 0))
                ->where('deleted_at', null)
                ->get()
                ->getRowArray();

            $organization['owner'] = $owner ? [
                'id'    => (int) $owner['id'],
                'name'  => trim(($owner['first_name'] ?? '') . ' ' . ($owner['last_name'] ?? '')),
                'email' => $owner['email'],
            ] : null;
            $organization['members_count'] = $db->table('users')
                ->where('organization_id', $organizationId)
                ->where('deleted_at', null)
                ->countAllResults();

            $subscription = $this->subscriptionService->getOrganizationSubscription($organizationId);
            $organization['subscription'] = $subscription ? [
                'name'   => $subscription['plan_name'] ?? null,
                'status' => $subscription['status'] ?? null,
            ] : null;
            $organization['report_border_color'] = in_array(
                $organization['report_border_color'] ?? '',
                self::REPORT_BORDER_COLORS,
                true
            ) ? $organization['report_border_color'] : 'blue';
            $organization['is_active'] = (int) $organization['is_active'];
        }
        unset($organization);

        return $this->respondSuccess($organizations);
    }

    public function updateReportBorderColor($id = null)
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();
        if (!$this->authorizeAdmin($user)) return $this->respondForbidden();

        $organization = $this->organizationModel->find((int) $id);
        if (!$organization) {
            return $this->respondError('Organization not found', 404);
        }

        $data = $this->request->getJSON(true) ?? [];
        $color = strtolower(trim((string) ($data['report_border_color'] ?? '')));
        if (!in_array($color, self::REPORT_BORDER_COLORS, true)) {
            return $this->respondError('Invalid border color', 422);
        }

        if (!$this->organizationModel->update((int) $id, ['report_border_color' => $color])) {
            return $this->respondError('Failed to update the border color', 500);
        }

        return $this->respondSuccess([
            'id'                  => (int) $id,
            'report_border_color' => $color,
        ], 'Report border color updated successfully');
    }
}
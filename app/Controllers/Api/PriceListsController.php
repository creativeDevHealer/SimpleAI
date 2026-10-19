<?php

namespace App\Controllers\Api;

use App\Libraries\Permissions;
use App\Libraries\QuoteCalculator;
use App\Models\PriceListItemModel;
use App\Models\PriceListModel;
use App\Models\QuoteElementTypeModel;
use App\Services\QuotePricingService;
use App\Traits\QuoteAccessTrait;
use Ramsey\Uuid\Uuid;

/**
 * Price lists, materials and prices (simpleai.pdf, screen 3.6).
 *
 * Organization lists are edited by holders of `approve_quotes`; system lists
 * only by the SimpleAI admin (who also uses these endpoints).
 */
class PriceListsController extends BaseApiController
{
    use QuoteAccessTrait;

    public const LIST_TYPES = ['standard', 'contractor', 'business', 'region', 'project', 'client'];

    protected QuotePricingService $pricing;
    protected PriceListModel $lists;
    protected PriceListItemModel $items;
    protected QuoteElementTypeModel $types;

    public function initController($request, $response, $logger)
    {
        parent::initController($request, $response, $logger);

        $this->pricing = new QuotePricingService();
        $this->lists   = new PriceListModel();
        $this->items   = new PriceListItemModel();
        $this->types   = new QuoteElementTypeModel();
    }

    /** GET /api/price-lists */
    public function index()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();

        return $this->respondSuccess($this->overview($user));
    }

    /** GET /api/price-lists/{uuid} */
    public function show($uuid)
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();

        $list = $this->pricing->findListByUuid((string) $uuid);
        if (!$list || !$this->canViewList($list, $user)) {
            return $this->respondError('Price list not found', 404);
        }
        return $this->respondSuccess($this->detail($list, $user));
    }

    /** GET /api/quote-element-types */
    public function elementTypes()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();

        return $this->respondSuccess($this->pricing->catalog()['types']);
    }

    /** POST /api/price-lists/personal  { source_uuid?, name? } — "my own settings". */
    public function createPersonal()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();
        if (!$this->userHasPermission($user, Permissions::APPROVE_QUOTES)) {
            return $this->respondForbidden('Only a manager can create the organization price list');
        }
        $orgId = $this->currentOrganizationId($user);
        if (!$orgId) {
            return $this->respondError('Your account is not linked to an organization', 422);
        }

        $data   = $this->input();
        $source = null;
        if (!empty($data['source_uuid'])) {
            $candidate = $this->pricing->findListByUuid((string) $data['source_uuid']);
            if ($candidate && $candidate['scope'] === 'system') {
                $source = $candidate;
            }
        }
        $source = $source ?? $this->pricing->systemDefault();
        if (!$source) {
            return $this->respondError('There is no default price list to copy yet', 422);
        }

        $name = trim(strip_tags((string) ($data['name'] ?? '')));
        $list = $this->pricing->copyToOrganization($source, $orgId, (int) $user->user_id, $name !== '' ? mb_substr($name, 0, 150) : null);
        return $this->respondSuccess($this->detail($list, $user), 'Price list created', 201);
    }

    /** POST /api/price-lists/{uuid}/activate — work with this list for new quotes. */
    public function activate($uuid)
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();
        if (!$this->userHasPermission($user, Permissions::APPROVE_QUOTES)) {
            return $this->respondForbidden('Only a manager can change the organization price list');
        }
        $orgId = $this->currentOrganizationId($user);
        $list  = $this->pricing->findListByUuid((string) $uuid);
        if (!$orgId || !$list || !$this->pricing->canUseList($list, $orgId)) {
            return $this->respondError('Price list not found', 404);
        }

        $this->pricing->useOwnList($orgId, $list['scope'] === 'organization');
        return $this->respondSuccess($this->overview($user), 'Price list selected');
    }

    /** PUT /api/price-lists/{uuid} */
    public function update($uuid)
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();
        $list = $this->pricing->findListByUuid((string) $uuid);
        if (!$list || !$this->canViewList($list, $user)) return $this->respondError('Price list not found', 404);
        if (!$this->canEditList($list, $user)) return $this->respondForbidden('You cannot edit this price list');

        $data   = $this->input();
        $update = [];
        if (isset($data['name']) && trim((string) $data['name']) !== '') {
            $update['name'] = mb_substr(trim(strip_tags((string) $data['name'])), 0, 150);
        }
        if (isset($data['list_type']) && in_array($data['list_type'], self::LIST_TYPES, true)) {
            $update['list_type'] = $data['list_type'];
        }
        if (isset($data['currency']) && preg_match('/^[A-Z]{3}$/', strtoupper((string) $data['currency']))) {
            $update['currency'] = strtoupper((string) $data['currency']);
        }
        if (array_key_exists('tax_label', $data)) {
            $update['tax_label'] = mb_substr(trim(strip_tags((string) $data['tax_label'])), 0, 40) ?: null;
        }
        if (array_key_exists('tax_rate', $data)) {
            $update['tax_rate'] = max(0.0, min(100.0, (float) $data['tax_rate']));
        }
        if (isset($data['unit_system']) && in_array($data['unit_system'], ['imperial', 'metric'], true)) {
            $update['unit_system'] = $data['unit_system'];
        }
        if (isset($data['rules']) && is_array($data['rules'])) {
            $update['rules'] = json_encode(QuoteCalculator::rules($data['rules']));
        }
        if (isset($data['hidden_element_types']) && is_array($data['hidden_element_types'])) {
            $codes = array_column($this->types->withDeleted()->findAll(), 'code');
            $update['hidden_element_types'] = json_encode(array_values(array_intersect($codes, $data['hidden_element_types'])));
        }
        if (array_key_exists('default_terms', $data)) {
            $update['default_terms'] = mb_substr(trim(strip_tags((string) $data['default_terms'])), 0, 10000) ?: null;
        }

        if ($update) {
            $this->lists->update((int) $list['id'], $update);
        }
        return $this->respondSuccess($this->detail($this->lists->find((int) $list['id']), $user), 'Price list saved');
    }

    /** DELETE /api/price-lists/{uuid} — the organization goes back to the admin defaults. */
    public function delete($uuid)
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();
        $list = $this->pricing->findListByUuid((string) $uuid);
        if (!$list || !$this->canViewList($list, $user)) return $this->respondError('Price list not found', 404);
        if (!$this->canEditList($list, $user)) return $this->respondForbidden('You cannot delete this price list');

        if ($list['scope'] === 'system') {
            $others = $this->lists->where('scope', 'system')->where('id !=', (int) $list['id'])->countAllResults();
            if ($others === 0) {
                return $this->respondError('The last system price list cannot be deleted', 422);
            }
            if ((int) $list['is_default'] === 1) {
                return $this->respondError('Choose another default list before deleting this one', 422);
            }
        }

        $this->lists->delete((int) $list['id']);
        return $this->respondSuccess(null, 'Price list deleted');
    }

    // =========================================================================
    // Materials (sections B/C)
    // =========================================================================

    /** POST /api/price-lists/{uuid}/items */
    public function createItem($uuid)
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();
        $list = $this->pricing->findListByUuid((string) $uuid);
        if (!$list || !$this->canViewList($list, $user)) return $this->respondError('Price list not found', 404);
        if (!$this->canEditList($list, $user)) return $this->respondForbidden('You cannot edit this price list');

        [$fields, $error] = $this->itemFields($this->input(), false);
        if ($error) return $this->respondError($error, 422);

        $fields['uuid']             = Uuid::uuid4()->toString();
        $fields['price_list_id']    = (int) $list['id'];
        $fields['price_updated_at'] = date('Y-m-d H:i:s');
        if (!isset($fields['sort_order'])) {
            $fields['sort_order'] = count($this->items->forList((int) $list['id']));
        }
        $id = $this->items->insert($fields, true);

        return $this->respondSuccess($this->pricing->presentItem($this->items->find($id)), 'Material added', 201);
    }

    /** PUT /api/price-lists/{uuid}/items/{itemUuid} */
    public function updateItem($uuid, $itemUuid)
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();
        $list = $this->pricing->findListByUuid((string) $uuid);
        if (!$list || !$this->canViewList($list, $user)) return $this->respondError('Price list not found', 404);
        if (!$this->canEditList($list, $user)) return $this->respondForbidden('You cannot edit this price list');

        $item = $this->items->where('price_list_id', (int) $list['id'])->where('uuid', (string) $itemUuid)->first();
        if (!$item) return $this->respondError('Material not found', 404);

        [$fields, $error] = $this->itemFields($this->input(), true);
        if ($error) return $this->respondError($error, 422);

        foreach (['material_price', 'labor_price', 'equipment_price', 'margin_pct'] as $priceField) {
            if (array_key_exists($priceField, $fields) && abs((float) $fields[$priceField] - (float) $item[$priceField]) > 0.0001) {
                $fields['price_updated_at'] = date('Y-m-d H:i:s');
                break;
            }
        }
        if ($fields) {
            $this->items->update((int) $item['id'], $fields);
        }
        return $this->respondSuccess($this->pricing->presentItem($this->items->find((int) $item['id'])), 'Material saved');
    }

    /** DELETE /api/price-lists/{uuid}/items/{itemUuid} */
    public function deleteItem($uuid, $itemUuid)
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();
        $list = $this->pricing->findListByUuid((string) $uuid);
        if (!$list || !$this->canViewList($list, $user)) return $this->respondError('Price list not found', 404);
        if (!$this->canEditList($list, $user)) return $this->respondForbidden('You cannot edit this price list');

        $item = $this->items->where('price_list_id', (int) $list['id'])->where('uuid', (string) $itemUuid)->first();
        if (!$item) return $this->respondError('Material not found', 404);

        $this->items->delete((int) $item['id']);
        return $this->respondSuccess(null, 'Material removed');
    }

    // =========================================================================
    // Helpers
    // =========================================================================

    private function overview(object $user): array
    {
        $orgId  = $this->currentOrganizationId($user);
        $own    = $this->pricing->organizationList($orgId);
        $active = $this->pricing->activeList($orgId);

        $lists = [];
        foreach ($this->pricing->availableLists($orgId) as $list) {
            $lists[] = array_merge($this->pricing->presentList($list), [
                'item_count' => $this->items->where('price_list_id', (int) $list['id'])->countAllResults(),
            ]);
        }

        return [
            'lists'                  => $lists,
            'active_uuid'            => $active['uuid'] ?? null,
            'organization_list_uuid' => $own['uuid'] ?? null,
            'uses_own_list'          => $own !== null && (int) $own['is_default'] === 1,
            'can_edit'               => $this->userHasPermission($user, Permissions::APPROVE_QUOTES),
            'has_organization'       => $orgId !== null,
        ];
    }

    private function detail(array $list, object $user): array
    {
        $isAdmin = $this->authorizeAdmin($user);
        $types   = $isAdmin
            ? array_map([$this->pricing, 'presentElementType'], $this->types->orderBy('sort_order', 'ASC')->findAll())
            : $this->pricing->catalog()['types'];

        return [
            'list'          => $this->pricing->presentList($list),
            'items'         => $this->pricing->presentItems((int) $list['id']),
            'element_types' => $types,
            'units'         => array_keys(QuoteCalculator::UNITS),
            'bases'         => QuoteCalculator::BASES,
            'can_edit'      => $this->canEditList($list, $user),
        ];
    }

    private function canViewList(array $list, object $user): bool
    {
        if ($list['scope'] === 'system' || $this->authorizeAdmin($user)) {
            return true;
        }
        return (int) $list['organization_id'] === (int) $this->currentOrganizationId($user);
    }

    private function canEditList(array $list, object $user): bool
    {
        if ($this->authorizeAdmin($user)) {
            return true;
        }
        if ($list['scope'] === 'system') {
            return false;
        }
        return (int) $list['organization_id'] === (int) $this->currentOrganizationId($user)
            && $this->userHasPermission($user, Permissions::APPROVE_QUOTES);
    }

    /**
     * @return array{0: array, 1: ?string}
     */
    private function itemFields(array $data, bool $partial): array
    {
        $fields = [];
        $codes  = array_column($this->types->withDeleted()->findAll(), 'code');

        if (!$partial || array_key_exists('element_type', $data)) {
            if (!in_array($data['element_type'] ?? '', $codes, true)) {
                return [[], 'Choose the element this material belongs to'];
            }
            $fields['element_type'] = $data['element_type'];
        }
        if (!$partial || array_key_exists('name_en', $data)) {
            $name = mb_substr(trim(strip_tags((string) ($data['name_en'] ?? ''))), 0, 190);
            if ($name === '') {
                return [[], 'The material needs a name'];
            }
            $fields['name_en'] = $name;
        }
        foreach (['name_he' => 190, 'sku' => 60, 'description' => 5000] as $field => $max) {
            if (array_key_exists($field, $data)) {
                $fields[$field] = mb_substr(trim(strip_tags((string) $data[$field])), 0, $max) ?: null;
            }
        }
        if (!$partial || array_key_exists('unit', $data)) {
            $unit = strtoupper((string) ($data['unit'] ?? ''));
            if (!isset(QuoteCalculator::UNITS[$unit])) {
                return [[], 'Choose a valid unit'];
            }
            $fields['unit'] = $unit;
        }
        foreach (['material_price', 'labor_price', 'equipment_price', 'min_price'] as $field) {
            if (array_key_exists($field, $data)) {
                $fields[$field] = round(max(0.0, (float) $data[$field]), 2);
            }
        }
        if (array_key_exists('waste_pct', $data)) {
            $fields['waste_pct'] = round(max(0.0, min(1000.0, (float) $data['waste_pct'])), 2);
        }
        if (array_key_exists('margin_pct', $data)) {
            $fields['margin_pct'] = round(max(-100.0, min(1000.0, (float) $data['margin_pct'])), 2);
        }
        if (array_key_exists('calc_basis', $data)) {
            $fields['calc_basis'] = in_array($data['calc_basis'], QuoteCalculator::BASES, true) ? $data['calc_basis'] : 'auto';
        }
        // How the finish looks in the 3D room view. Anything unrecognised
        // means "work it out from the name", never an error.
        if (array_key_exists('finish_color', $data)) {
            $color = strtolower(trim((string) $data['finish_color']));
            $fields['finish_color'] = preg_match('/^#[0-9a-f]{6}$/', $color) ? $color : null;
        }
        if (array_key_exists('finish_texture', $data)) {
            $fields['finish_texture'] = in_array($data['finish_texture'], PriceListItemModel::FINISH_TEXTURES, true) ? $data['finish_texture'] : null;
        }
        if (array_key_exists('is_active', $data)) {
            $fields['is_active'] = QuoteCalculator::truthy($data['is_active']) ? 1 : 0;
        }
        if (array_key_exists('sort_order', $data)) {
            $fields['sort_order'] = (int) $data['sort_order'];
        }
        return [$fields, null];
    }
}

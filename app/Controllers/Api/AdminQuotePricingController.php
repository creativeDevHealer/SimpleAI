<?php

namespace App\Controllers\Api;

use App\Models\PriceListModel;
use App\Models\QuoteElementTypeModel;
use App\Services\QuotePricingService;
use Ramsey\Uuid\Uuid;

/**
 * Admin side of quote pricing (simpleai.pdf, 3.6 "once for us in the admin").
 *
 * Element types (section A) and the system price lists every user starts from.
 * Materials of a system list are edited through PriceListsController, which
 * lets the admin write to system lists.
 */
class AdminQuotePricingController extends BaseApiController
{
    public const GEOMETRIES = ['line', 'polygon', 'opening', 'point'];

    protected QuoteElementTypeModel $types;
    protected PriceListModel $lists;
    protected QuotePricingService $pricing;

    public function initController($request, $response, $logger)
    {
        parent::initController($request, $response, $logger);

        $this->types   = new QuoteElementTypeModel();
        $this->lists   = new PriceListModel();
        $this->pricing = new QuotePricingService();
    }

    // =========================================================================
    // Element types (section A)
    // =========================================================================

    /** GET /api/admin/quote-element-types */
    public function elementTypes()
    {
        if ($error = $this->requireAdmin()) return $error;

        $rows = $this->types->orderBy('sort_order', 'ASC')->orderBy('id', 'ASC')->findAll();
        return $this->respondSuccess(array_map([$this->pricing, 'presentElementType'], $rows));
    }

    /** POST /api/admin/quote-element-types */
    public function createElementType()
    {
        if ($error = $this->requireAdmin()) return $error;

        $data = $this->body();
        $code = strtolower(trim((string) ($data['code'] ?? '')));
        if (!preg_match('/^[a-z][a-z0-9_]{1,39}$/', $code)) {
            return $this->respondError('The code must start with a letter and use only a-z, 0-9 and _', 422);
        }
        [$fields, $error] = $this->typeFields($data, false);
        if ($error) return $this->respondError($error, 422);

        $existing = $this->types->withDeleted()->where('code', $code)->first();
        if ($existing && $existing['deleted_at'] === null) {
            return $this->respondError('An element with this code already exists', 422);
        }
        if ($existing) {
            // Re-creating a deleted code restores it so old drawings keep their element.
            $this->types->withDeleted()->update((int) $existing['id'], array_merge($fields, ['deleted_at' => null]));
            $id = (int) $existing['id'];
        } else {
            $id = $this->types->insert(array_merge($fields, ['code' => $code]), true);
        }

        return $this->respondSuccess($this->pricing->presentElementType($this->types->find($id)), 'Element added', 201);
    }

    /** PUT /api/admin/quote-element-types/{id} — the code never changes. */
    public function updateElementType($id)
    {
        if ($error = $this->requireAdmin()) return $error;

        $row = $this->types->find((int) $id);
        if (!$row) return $this->respondError('Element not found', 404);

        [$fields, $error] = $this->typeFields($this->body(), true);
        if ($error) return $this->respondError($error, 422);
        if ($fields) {
            $this->types->update((int) $row['id'], $fields);
        }
        return $this->respondSuccess($this->pricing->presentElementType($this->types->find((int) $row['id'])), 'Element saved');
    }

    /** DELETE /api/admin/quote-element-types/{id} */
    public function deleteElementType($id)
    {
        if ($error = $this->requireAdmin()) return $error;

        $row = $this->types->find((int) $id);
        if (!$row) return $this->respondError('Element not found', 404);
        if (in_array($row['code'], ['wall', 'room'], true)) {
            return $this->respondError('Walls and rooms are needed by the drawing and can only be deactivated', 422);
        }

        $this->types->delete((int) $row['id']);
        return $this->respondSuccess(null, 'Element removed');
    }

    // =========================================================================
    // System price lists
    // =========================================================================

    /** GET /api/admin/price-lists */
    public function priceLists()
    {
        if ($error = $this->requireAdmin()) return $error;

        $lists = [];
        foreach ($this->lists->systemLists() as $list) {
            $lists[] = array_merge($this->pricing->presentList($list), [
                'item_count' => count($this->pricing->presentItems((int) $list['id'])),
            ]);
        }
        return $this->respondSuccess($lists);
    }

    /** POST /api/admin/price-lists  { name, copy_from_uuid? } */
    public function createPriceList()
    {
        if ($error = $this->requireAdmin()) return $error;

        $data = $this->body();
        $name = mb_substr(trim(strip_tags((string) ($data['name'] ?? ''))), 0, 150);
        if ($name === '') {
            return $this->respondError('The price list needs a name', 422);
        }

        $source = !empty($data['copy_from_uuid']) ? $this->pricing->findListByUuid((string) $data['copy_from_uuid']) : null;
        $isFirst = $this->lists->where('scope', 'system')->countAllResults() === 0;

        $db = \Config\Database::connect();
        $db->transStart();

        $listId = $this->lists->insert([
            'uuid'                 => Uuid::uuid4()->toString(),
            'scope'                => 'system',
            'name'                 => $name,
            'list_type'            => $source['list_type'] ?? 'standard',
            'currency'             => $source['currency'] ?? 'USD',
            'tax_label'            => $source['tax_label'] ?? 'Sales tax',
            'tax_rate'             => $source['tax_rate'] ?? 0,
            'unit_system'          => $source['unit_system'] ?? 'imperial',
            'rules'                => $source['rules'] ?? null,
            'hidden_element_types' => $source['hidden_element_types'] ?? null,
            'default_terms'        => $source['default_terms'] ?? null,
            'is_default'           => $isFirst ? 1 : 0,
            'source_price_list_id' => $source ? (int) $source['id'] : null,
        ], true);

        if ($source) {
            $items = new \App\Models\PriceListItemModel();
            foreach ($items->forList((int) $source['id']) as $item) {
                unset($item['id'], $item['created_at'], $item['updated_at'], $item['deleted_at']);
                $item['uuid']           = Uuid::uuid4()->toString();
                $item['price_list_id']  = $listId;
                $item['source_item_id'] = null;
                $items->insert($item);
            }
        }

        $db->transComplete();

        return $this->respondSuccess($this->pricing->presentList($this->lists->find($listId)), 'Price list created', 201);
    }

    /** POST /api/admin/price-lists/{uuid}/default */
    public function setDefault($uuid)
    {
        if ($error = $this->requireAdmin()) return $error;

        $list = $this->pricing->findListByUuid((string) $uuid);
        if (!$list || $list['scope'] !== 'system') return $this->respondError('Price list not found', 404);

        $this->lists->where('scope', 'system')->set(['is_default' => 0])->update();
        $this->lists->update((int) $list['id'], ['is_default' => 1]);
        return $this->priceLists();
    }

    // =========================================================================
    // Helpers
    // =========================================================================

    private function requireAdmin()
    {
        $user = $this->checkToken();
        if (!$user) return $this->respondUnauthorized();
        if (!$this->authorizeAdmin($user)) return $this->respondForbidden('Admins only');
        return null;
    }

    private function body(): array
    {
        try {
            $data = $this->request->getJSON(true);
        } catch (\Throwable $e) {
            $data = null;
        }
        return is_array($data) ? $data : ($this->request->getPost() ?: []);
    }

    /**
     * @return array{0: array, 1: ?string}
     */
    private function typeFields(array $data, bool $partial): array
    {
        $fields = [];
        if (!$partial || array_key_exists('name_en', $data)) {
            $name = mb_substr(trim(strip_tags((string) ($data['name_en'] ?? ''))), 0, 100);
            if ($name === '') {
                return [[], 'The element needs an English name'];
            }
            $fields['name_en'] = $name;
        }
        if (array_key_exists('name_he', $data)) {
            $fields['name_he'] = mb_substr(trim(strip_tags((string) $data['name_he'])), 0, 100) ?: null;
        }
        if (!$partial || array_key_exists('geometry', $data)) {
            if (!in_array($data['geometry'] ?? '', self::GEOMETRIES, true)) {
                return [[], 'Choose how the element is drawn'];
            }
            $fields['geometry'] = $data['geometry'];
        }
        foreach (['default_height', 'default_width'] as $field) {
            if (array_key_exists($field, $data)) {
                $fields[$field] = is_numeric($data[$field]) && (float) $data[$field] > 0 ? round((float) $data[$field], 3) : null;
            }
        }
        if (array_key_exists('icon', $data)) {
            $fields['icon'] = preg_match('/^mdi-[a-z0-9\-]{1,55}$/', (string) $data['icon']) ? $data['icon'] : null;
        }
        if (array_key_exists('color', $data)) {
            $fields['color'] = preg_match('/^#[0-9a-fA-F]{3,8}$/', (string) $data['color']) ? $data['color'] : null;
        }
        foreach (['is_priced', 'is_active'] as $flag) {
            if (array_key_exists($flag, $data)) {
                $fields[$flag] = !empty($data[$flag]) && $data[$flag] !== '0' ? 1 : 0;
            }
        }
        if (array_key_exists('sort_order', $data)) {
            $fields['sort_order'] = (int) $data['sort_order'];
        }
        return [$fields, null];
    }
}

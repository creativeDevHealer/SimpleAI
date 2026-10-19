<?php

namespace App\Services;

use App\Libraries\QuoteCalculator;
use App\Models\PriceListItemModel;
use App\Models\PriceListModel;
use App\Models\QuoteElementTypeModel;
use Ramsey\Uuid\Uuid;

/**
 * Price lists and the drawing element catalog (simpleai.pdf, screen 3.6).
 *
 * The admin maintains system lists for every user. An organization may copy a
 * system list into its own list and choose which one it works with — "our
 * defaults" or "my own settings".
 */
class QuotePricingService
{
    protected PriceListModel $lists;
    protected PriceListItemModel $items;
    protected QuoteElementTypeModel $types;

    public function __construct()
    {
        $this->lists = new PriceListModel();
        $this->items = new PriceListItemModel();
        $this->types = new QuoteElementTypeModel();
    }

    // =========================================================================
    // Resolution
    // =========================================================================

    public function systemDefault(): ?array
    {
        return $this->lists->defaultSystemList();
    }

    public function organizationList(?int $organizationId): ?array
    {
        return $organizationId ? $this->lists->organizationList($organizationId) : null;
    }

    /**
     * The list new quotes of an organization are priced with: its own list
     * when it chose to work with it, otherwise the admin's default list.
     */
    public function activeList(?int $organizationId): ?array
    {
        $own = $this->organizationList($organizationId);
        if ($own && (int) $own['is_default'] === 1) {
            return $own;
        }
        return $this->systemDefault() ?? $own;
    }

    /**
     * Every list the organization may price with.
     */
    public function availableLists(?int $organizationId): array
    {
        $lists = $this->lists->systemLists();
        $own   = $this->organizationList($organizationId);
        if ($own) {
            $lists[] = $own;
        }
        return $lists;
    }

    public function canUseList(array $list, ?int $organizationId): bool
    {
        if (($list['scope'] ?? '') === 'system') {
            return true;
        }
        return $organizationId !== null && (int) ($list['organization_id'] ?? 0) === (int) $organizationId;
    }

    public function findList(int $id, bool $withDeleted = false): ?array
    {
        return $withDeleted ? $this->lists->withDeleted()->find($id) : $this->lists->find($id);
    }

    public function findListByUuid(string $uuid): ?array
    {
        return $this->lists->findByUuid($uuid);
    }

    // =========================================================================
    // Element catalog (section A)
    // =========================================================================

    /**
     * @return array{types: array, geometry: array<string, string>, unpriced: string[]}
     */
    public function catalog(): array
    {
        return [
            'types'    => array_map([$this, 'presentElementType'], $this->types->getActive()),
            'geometry' => $this->types->geometryMap() + QuoteCalculator::DEFAULT_GEOMETRY,
            'unpriced' => $this->types->unpricedCodes() ?: ['room'],
        ];
    }

    public function presentElementType(array $row): array
    {
        return [
            'id'             => (int) $row['id'],
            'code'           => $row['code'],
            'name_en'        => $row['name_en'],
            'name_he'        => $row['name_he'],
            'geometry'       => $row['geometry'],
            'is_priced'      => (int) $row['is_priced'] === 1,
            'default_height' => $row['default_height'] !== null ? (float) $row['default_height'] : null,
            'default_width'  => $row['default_width'] !== null ? (float) $row['default_width'] : null,
            'icon'           => $row['icon'],
            'color'          => $row['color'],
            'sort_order'     => (int) $row['sort_order'],
            'is_active'      => (int) $row['is_active'] === 1,
        ];
    }

    // =========================================================================
    // Presentation
    // =========================================================================

    public function presentList(array $list): array
    {
        $hidden = json_decode((string) ($list['hidden_element_types'] ?? '[]'), true);

        return [
            'id'                   => (int) $list['id'],
            'uuid'                 => $list['uuid'],
            'scope'                => $list['scope'],
            'organization_id'      => $list['organization_id'] !== null ? (int) $list['organization_id'] : null,
            'name'                 => $list['name'],
            'list_type'            => $list['list_type'],
            'currency'             => $list['currency'],
            'tax_label'            => $list['tax_label'],
            'tax_rate'             => (float) $list['tax_rate'],
            'unit_system'          => $list['unit_system'],
            'rules'                => QuoteCalculator::rules($list['rules'] ?? null),
            'hidden_element_types' => is_array($hidden) ? array_values($hidden) : [],
            'default_terms'        => $list['default_terms'],
            'is_default'           => (int) $list['is_default'] === 1,
            'source_price_list_id' => $list['source_price_list_id'] !== null ? (int) $list['source_price_list_id'] : null,
            'updated_at'           => $list['updated_at'],
        ];
    }

    public function presentItem(array $item): array
    {
        $out = [
            'id'               => (int) $item['id'],
            'uuid'             => $item['uuid'],
            'price_list_id'    => (int) $item['price_list_id'],
            'element_type'     => $item['element_type'],
            'name_en'          => $item['name_en'],
            'name_he'          => $item['name_he'],
            'description'      => $item['description'],
            'sku'              => $item['sku'],
            'unit'             => $item['unit'],
            'material_price'   => (float) $item['material_price'],
            'labor_price'      => (float) $item['labor_price'],
            'equipment_price'  => (float) $item['equipment_price'],
            'waste_pct'        => (float) $item['waste_pct'],
            'margin_pct'       => (float) $item['margin_pct'],
            'min_price'        => (float) $item['min_price'],
            'calc_basis'       => $item['calc_basis'],
            'finish_color'     => $item['finish_color'] ?? null,
            'finish_texture'   => $item['finish_texture'] ?? null,
            'is_active'        => (int) $item['is_active'] === 1,
            'sort_order'       => (int) $item['sort_order'],
            'source_item_id'   => $item['source_item_id'] !== null ? (int) $item['source_item_id'] : null,
            'price_updated_at' => $item['price_updated_at'],
        ];
        $out['sale_price'] = round(QuoteCalculator::salePrice($out), 2);
        return $out;
    }

    public function presentItems(int $priceListId, bool $activeOnly = false): array
    {
        return array_map([$this, 'presentItem'], $this->items->forList($priceListId, $activeOnly));
    }

    // =========================================================================
    // Organization lists
    // =========================================================================

    /**
     * Copy a list (usually the admin default) into the organization's own list.
     * Each copied item remembers its source so quotes can be re-mapped later.
     */
    public function copyToOrganization(array $source, int $organizationId, int $userId, ?string $name = null): array
    {
        $existing = $this->organizationList($organizationId);
        if ($existing) {
            return $existing;
        }

        $db = \Config\Database::connect();
        $db->transStart();

        $listId = $this->lists->insert([
            'uuid'                 => Uuid::uuid4()->toString(),
            'scope'                => 'organization',
            'organization_id'      => $organizationId,
            'user_id'              => $userId,
            'name'                 => $name ?: $source['name'],
            'list_type'            => $source['list_type'] ?? 'standard',
            'currency'             => $source['currency'] ?? 'USD',
            'tax_label'            => $source['tax_label'] ?? 'Sales tax',
            'tax_rate'             => $source['tax_rate'] ?? 0,
            'unit_system'          => $source['unit_system'] ?? 'imperial',
            'rules'                => $source['rules'] ?? json_encode(QuoteCalculator::DEFAULT_RULES),
            'hidden_element_types' => $source['hidden_element_types'] ?? json_encode([]),
            'default_terms'        => $source['default_terms'] ?? null,
            'is_default'           => 1,
            'source_price_list_id' => (int) $source['id'],
        ], true);

        foreach ($this->items->forList((int) $source['id']) as $item) {
            $copy = $item;
            unset($copy['id'], $copy['created_at'], $copy['updated_at'], $copy['deleted_at']);
            $copy['uuid']           = Uuid::uuid4()->toString();
            $copy['price_list_id']  = $listId;
            $copy['source_item_id'] = (int) $item['id'];
            $this->items->insert($copy);
        }

        $db->transComplete();

        return $this->lists->find($listId);
    }

    /**
     * Choose between the admin defaults and the organization's own list.
     */
    public function useOwnList(int $organizationId, bool $useOwn): void
    {
        $own = $this->organizationList($organizationId);
        if ($own) {
            $this->lists->update((int) $own['id'], ['is_default' => $useOwn ? 1 : 0]);
        }
    }

    // =========================================================================
    // Item mapping between lists
    // =========================================================================

    /**
     * Map item ids of one list onto another. Items match when they are the same
     * row, were copied from one another, share a source, or have the same
     * element type and English name.
     *
     * @return array<int, int> old item id => new item id
     */
    public function mapItems(array $oldItems, array $newItems): array
    {
        $bySource = [];
        $byId     = [];
        $byName   = [];
        foreach ($newItems as $n) {
            $byId[(int) $n['id']] = (int) $n['id'];
            if ($n['source_item_id'] !== null) {
                $bySource[(int) $n['source_item_id']] = (int) $n['id'];
            }
            $byName[$n['element_type'] . '|' . mb_strtolower(trim((string) $n['name_en']))] = (int) $n['id'];
        }

        $map = [];
        foreach ($oldItems as $o) {
            $oid = (int) $o['id'];
            $src = $o['source_item_id'] !== null ? (int) $o['source_item_id'] : null;
            $key = $o['element_type'] . '|' . mb_strtolower(trim((string) $o['name_en']));

            if (isset($byId[$oid])) {
                $map[$oid] = $byId[$oid];
            } elseif (isset($bySource[$oid])) {
                $map[$oid] = $bySource[$oid];
            } elseif ($src !== null && isset($byId[$src])) {
                $map[$oid] = $byId[$src];
            } elseif ($src !== null && isset($bySource[$src])) {
                $map[$oid] = $bySource[$src];
            } elseif (isset($byName[$key])) {
                $map[$oid] = $byName[$key];
            }
        }
        return $map;
    }
}

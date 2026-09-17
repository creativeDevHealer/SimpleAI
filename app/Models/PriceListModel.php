<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Price lists: the admin's system lists and each organization's own list.
 */
class PriceListModel extends Model
{
    protected $table      = 'price_lists';
    protected $primaryKey = 'id';
    protected $useAutoIncrement = true;

    protected $allowedFields = [
        'uuid',
        'scope',
        'organization_id',
        'user_id',
        'name',
        'list_type',
        'currency',
        'tax_label',
        'tax_rate',
        'unit_system',
        'rules',
        'hidden_element_types',
        'default_terms',
        'is_default',
        'source_price_list_id',
        'created_at',
        'updated_at',
        'deleted_at',
    ];

    protected $useTimestamps  = true;
    protected $createdField   = 'created_at';
    protected $updatedField   = 'updated_at';
    protected $useSoftDeletes = true;
    protected $deletedField   = 'deleted_at';

    public function findByUuid(string $uuid): ?array
    {
        return $this->where('uuid', $uuid)->first();
    }

    public function systemLists(): array
    {
        return $this->where('scope', 'system')->orderBy('is_default', 'DESC')->orderBy('name', 'ASC')->findAll();
    }

    public function defaultSystemList(): ?array
    {
        return $this->where('scope', 'system')->orderBy('is_default', 'DESC')->orderBy('id', 'ASC')->first();
    }

    public function organizationList(int $organizationId): ?array
    {
        if ($organizationId <= 0) {
            return null;
        }
        return $this->where('scope', 'organization')
            ->where('organization_id', $organizationId)
            ->orderBy('id', 'ASC')
            ->first();
    }
}

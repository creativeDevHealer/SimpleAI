<?php

namespace App\Services;

use App\Libraries\QuoteCalculator;
use App\Models\PriceListItemModel;
use App\Models\QuoteAttachmentModel;
use App\Models\QuoteDrawingModel;
use App\Models\QuoteDrawingVersionModel;
use App\Models\QuoteItemModel;
use App\Models\QuoteModel;
use App\Models\UsersModel;
use Ramsey\Uuid\Uuid;

/**
 * Quote lifecycle (simpleai.pdf, chapters 2–3): creation, drawing saves, the
 * bill-of-quantities pipeline of screen 3.2, line edits, revisions and totals.
 *
 * Nothing here changes a quote silently: quantities are only recalculated when
 * the user asks for it, and any change to a sent or signed quote turns it back
 * into a draft with a new revision number.
 */
class QuoteService
{
    public const MAX_ELEMENTS = 2000;
    public const TYPES        = ['standard', 'drawing', 'pdf_plan', 'photo'];
    public const LOCALES      = ['en', 'he'];

    /** Fields of the quote header that the client may write. */
    public const HEADER_FIELDS = [
        'title', 'file_name', 'client_name', 'phone', 'address', 'visit_date', 'purpose',
        'structure_description', 'structure_image', 'notes',
        'recipient_first_name', 'recipient_last_name', 'recipient_address', 'recipient_zip',
        'recipient_phone', 'recipient_email', 'claim_number', 'received_date',
        'quote_date', 'valid_until', 'terms', 'locale', 'tax_rate', 'tax_label', 'unit_system', 'currency',
    ];

    private const DATE_FIELDS = ['visit_date', 'received_date', 'quote_date', 'valid_until'];

    protected QuoteModel $quotes;
    protected QuoteDrawingModel $drawings;
    protected QuoteDrawingVersionModel $versions;
    protected QuoteItemModel $items;
    protected PriceListItemModel $listItems;
    protected QuoteAttachmentModel $attachments;
    protected QuotePricingService $pricing;

    public function __construct(?QuotePricingService $pricing = null)
    {
        $this->quotes      = new QuoteModel();
        $this->drawings    = new QuoteDrawingModel();
        $this->versions    = new QuoteDrawingVersionModel();
        $this->items       = new QuoteItemModel();
        $this->listItems   = new PriceListItemModel();
        $this->attachments = new QuoteAttachmentModel();
        $this->pricing     = $pricing ?? new QuotePricingService();
    }

    // =========================================================================
    // Create / update / duplicate
    // =========================================================================

    public function create(array $data, object $user): array
    {
        $userId  = (int) $user->user_id;
        $userRow = (new UsersModel())->find($userId) ?? [];
        $orgId   = !empty($userRow['organization_id']) ? (int) $userRow['organization_id'] : null;

        // Offline clients send their own uuid; a retried create returns the same quote.
        $uuid = isset($data['uuid']) && Uuid::isValid((string) $data['uuid']) ? (string) $data['uuid'] : Uuid::uuid4()->toString();
        $existing = $this->quotes->withDeleted()->where('uuid', $uuid)->first();
        if ($existing) {
            if ((int) $existing['user_id'] === $userId && $existing['deleted_at'] === null) {
                return $existing;
            }
            $uuid = Uuid::uuid4()->toString();
        }

        $list   = $this->pricing->activeList($orgId);
        $header = $this->pickHeader($data);
        $locale = $header['locale'] ?? 'en';
        $number = $this->nextNumber('quotes', 'quote_number', $orgId, $userId);

        $row = array_merge($header, [
            'uuid'            => $uuid,
            'user_id'         => $userId,
            'organization_id' => $orgId,
            'quote_number'    => $number,
            'quote_type'      => in_array($data['quote_type'] ?? '', self::TYPES, true) ? $data['quote_type'] : 'drawing',
            'status'          => 'draft',
            'revision'        => 1,
            'locale'          => $locale,
            'price_list_id'   => $list['id'] ?? null,
            'currency'        => $list['currency'] ?? 'USD',
            'tax_label'       => $list['tax_label'] ?? null,
            'tax_rate'        => $list['tax_rate'] ?? 0,
            'unit_system'     => $header['unit_system'] ?? ($list['unit_system'] ?? 'imperial'),
        ]);
        $row['quote_date']  = $row['quote_date'] ?? date('Y-m-d');
        $row['valid_until'] = $row['valid_until'] ?? date('Y-m-d', strtotime('+30 days'));
        $row['terms']       = $row['terms'] ?? ($list['default_terms'] ?? null);
        if (trim((string) ($row['title'] ?? '')) === '') {
            $row['title'] = ($locale === 'he' ? 'הצעת מחיר #' : 'Quote #') . $number;
        }

        $id = $this->quotes->insert($row, true);
        $this->drawings->insert([
            'quote_id'   => $id,
            'data'       => json_encode(self::emptyDrawing($row['unit_system'])),
            'revision'   => 0,
            'updated_by' => $userId,
        ]);

        return $this->quotes->find($id);
    }

    /**
     * Update header fields (screen 0 and the quote recipient).
     */
    public function updateHeader(array $quote, array $data): array
    {
        $update = $this->pickHeader($data, true);
        if ($update === []) {
            return $quote;
        }

        $this->quotes->update((int) $quote['id'], $update);
        $this->touchRevision($quote);

        if (array_key_exists('tax_rate', $update)) {
            $this->recalcTotals($this->quotes->find((int) $quote['id']));
        }
        return $this->quotes->find((int) $quote['id']);
    }

    public function duplicate(array $quote, array $data, int $userId): array
    {
        $db = \Config\Database::connect();
        $db->transStart();

        $orgId  = $quote['organization_id'] !== null ? (int) $quote['organization_id'] : null;
        $number = $this->nextNumber('quotes', 'quote_number', $orgId, $userId);
        $copy   = $quote;
        unset($copy['id'], $copy['created_at'], $copy['updated_at'], $copy['deleted_at']);

        $suffix = ($quote['locale'] ?? 'en') === 'he' ? ' - עותק' : ' - Copy';
        $title  = trim((string) ($data['title'] ?? ''));
        $copy   = array_merge($copy, [
            'uuid'                          => Uuid::uuid4()->toString(),
            'user_id'                       => $userId,
            'quote_number'                  => $number,
            'title'                         => $title !== '' ? $title : ($quote['title'] . $suffix),
            'status'                        => 'draft',
            'revision'                      => 1,
            'share_token'                   => null,
            'sent_at'                       => null,
            'client_signature'              => null,
            'client_signed_name'            => null,
            'signed_at'                     => null,
            'signed_ip'                     => null,
            'finalized_at'                  => null,
            'finalized_by'                  => null,
            'finalized_with_missing_prices' => 0,
            'last_pdf_path'                 => null,
            'source_quote_id'               => (int) $quote['id'],
            'quote_date'                    => date('Y-m-d'),
            'valid_until'                   => date('Y-m-d', strtotime('+30 days')),
        ]);
        foreach (['client_name', 'address', 'recipient_first_name', 'recipient_last_name', 'claim_number'] as $field) {
            if (array_key_exists($field, $data)) {
                $copy[$field] = $this->cleanText($data[$field]);
            }
        }
        $newId = $this->quotes->insert($copy, true);

        $drawing = $this->drawings->forQuote((int) $quote['id']);
        $this->drawings->insert([
            'quote_id'   => $newId,
            'data'       => $drawing['data'] ?? json_encode(self::emptyDrawing($quote['unit_system'])),
            'revision'   => (int) ($drawing['revision'] ?? 0),
            'updated_by' => $userId,
        ]);
        $this->quotes->update($newId, [
            'drawing_revision'       => (int) ($drawing['revision'] ?? 0),
            'items_drawing_revision' => (int) $quote['items_drawing_revision'],
        ]);

        foreach ($this->items->forQuote((int) $quote['id']) as $item) {
            unset($item['id'], $item['created_at'], $item['updated_at'], $item['deleted_at']);
            $item['uuid']     = Uuid::uuid4()->toString();
            $item['quote_id'] = $newId;
            $this->items->insert($item);
        }

        foreach ($this->attachments->forQuote((int) $quote['id']) as $att) {
            unset($att['id'], $att['created_at'], $att['updated_at']);
            $att['uuid']     = Uuid::uuid4()->toString();
            $att['quote_id'] = $newId;
            $this->attachments->insert($att);
        }

        $db->transComplete();

        $new = $this->quotes->find($newId);
        $this->recalcTotals($new);
        return $this->quotes->find($newId);
    }

    /**
     * Next sequential document number for an organization (or a solo user).
     * Soft-deleted rows are included so a number is never reused.
     */
    public function nextNumber(string $table, string $column, ?int $orgId, int $userId, int $start = 1001): int
    {
        $builder = \Config\Database::connect()->table($table)->selectMax($column, 'max_no');
        if ($orgId) {
            $builder->where('organization_id', $orgId);
        } else {
            $builder->where('user_id', $userId);
        }
        $max = (int) ($builder->get()->getRowArray()['max_no'] ?? 0);
        return $max >= $start ? $max + 1 : $start;
    }

    // =========================================================================
    // Revisions ("edit the quote at different construction stages")
    // =========================================================================

    /**
     * Editing a sent or signed quote turns it back into a draft with a new
     * revision; the old client signature no longer applies.
     */
    public function touchRevision(array $quote): void
    {
        if (!in_array($quote['status'] ?? 'draft', ['sent', 'signed'], true)) {
            return;
        }
        $this->quotes->update((int) $quote['id'], [
            'status'             => 'draft',
            'revision'           => (int) $quote['revision'] + 1,
            'client_signature'   => null,
            'client_signed_name' => null,
            'signed_at'          => null,
            'signed_ip'          => null,
            'finalized_at'       => null,
            'finalized_by'       => null,
        ]);
    }

    // =========================================================================
    // Drawing (screen 3.1)
    // =========================================================================

    public static function emptyDrawing(?string $unitSystem = 'imperial'): array
    {
        return [
            'version'    => 1,
            'unitSystem' => $unitSystem === 'metric' ? 'metric' : 'imperial',
            'elements'   => [],
            'notes'      => [],
            'meta'       => [],
        ];
    }

    public static function decodeDrawing(?string $json, ?string $unitSystem = 'imperial'): array
    {
        $data = $json ? json_decode($json, true) : null;
        if (!is_array($data)) {
            return self::emptyDrawing($unitSystem);
        }
        return array_merge(self::emptyDrawing($unitSystem), $data);
    }

    /**
     * Keep only known fields with sane types before a drawing is stored.
     */
    public static function sanitizeDrawing(array $data): array
    {
        $out = self::emptyDrawing($data['unitSystem'] ?? 'imperial');
        $id  = static fn($v) => substr((string) preg_replace('/[^A-Za-z0-9_\-]/', '', (string) $v), 0, 64);
        $txt = static fn($v, int $max = 500) => mb_substr(trim(strip_tags((string) $v)), 0, $max);

        $elements = array_values(array_filter((array) ($data['elements'] ?? []), 'is_array'));
        foreach (array_slice($elements, 0, self::MAX_ELEMENTS) as $el) {
            $elId = $id($el['id'] ?? '');
            $type = substr((string) preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) ($el['type'] ?? ''))), 0, 40);
            if ($elId === '' || $type === '') {
                continue;
            }
            $clean = ['id' => $elId, 'type' => $type];

            if (isset($el['points']) && is_array($el['points'])) {
                $clean['points'] = [];
                foreach (array_slice($el['points'], 0, 500) as $p) {
                    if (is_array($p) && isset($p[0], $p[1]) && is_numeric($p[0]) && is_numeric($p[1])) {
                        $clean['points'][] = [round((float) $p[0], 4), round((float) $p[1], 4)];
                    }
                }
            }
            foreach (['height', 'thickness', 'width', 'offset', 'count'] as $k) {
                if (isset($el[$k]) && is_numeric($el[$k])) {
                    $clean[$k] = round(max(0.0, (float) $el[$k]), 4);
                }
            }
            foreach (['wallId', 'room'] as $k) {
                if (!empty($el[$k]) && is_scalar($el[$k])) {
                    $clean[$k] = $id($el[$k]);
                }
            }
            if (isset($el['materialId']) && is_numeric($el['materialId']) && (int) $el['materialId'] > 0) {
                $clean['materialId'] = (int) $el['materialId'];
            }
            foreach (['label', 'note'] as $k) {
                if (isset($el[$k]) && is_scalar($el[$k]) && trim((string) $el[$k]) !== '') {
                    $clean[$k] = $txt($el[$k]);
                }
            }
            if (isset($el['meta']) && is_array($el['meta'])) {
                $meta = [];
                if (isset($el['meta']['confidence']) && is_numeric($el['meta']['confidence'])) {
                    $meta['confidence'] = round(max(0.0, min(1.0, (float) $el['meta']['confidence'])), 3);
                }
                if (isset($el['meta']['source']) && in_array($el['meta']['source'], ['ai', 'manual'], true)) {
                    $meta['source'] = $el['meta']['source'];
                }
                if (!empty($el['meta']['material_hint'])) {
                    $meta['material_hint'] = $txt($el['meta']['material_hint'], 190);
                }
                if ($meta) {
                    $clean['meta'] = $meta;
                }
            }
            $out['elements'][] = $clean;
        }

        foreach (array_slice(array_values(array_filter((array) ($data['notes'] ?? []), 'is_array')), 0, 200) as $note) {
            $text = $txt($note['text'] ?? '', 1000);
            if ($text === '' || !isset($note['x'], $note['y']) || !is_numeric($note['x']) || !is_numeric($note['y'])) {
                continue;
            }
            $out['notes'][] = [
                'id'   => $id($note['id'] ?? bin2hex(random_bytes(4))),
                'x'    => round((float) $note['x'], 4),
                'y'    => round((float) $note['y'], 4),
                'text' => $text,
            ];
        }

        if (isset($data['meta']) && is_array($data['meta'])) {
            $meta = [];
            foreach (['source', 'space_mode', 'notes'] as $k) {
                if (isset($data['meta'][$k]) && is_scalar($data['meta'][$k])) {
                    $meta[$k] = $txt($data['meta'][$k], 2000);
                }
            }
            if (isset($data['meta']['overall_confidence']) && is_numeric($data['meta']['overall_confidence'])) {
                $meta['overall_confidence'] = round(max(0.0, min(1.0, (float) $data['meta']['overall_confidence'])), 3);
            }
            if (isset($data['meta']['needs_review']) && is_array($data['meta']['needs_review'])) {
                $meta['needs_review'] = array_values(array_map(static fn($v) => $txt($v, 300), array_slice(array_filter($data['meta']['needs_review'], 'is_scalar'), 0, 30)));
            }
            $out['meta'] = $meta;
        }

        return $out;
    }

    /**
     * Store the drawing. `revision` increments on every save so the quantities
     * screen can warn that it was calculated from an older drawing.
     *
     * @return array{conflict: bool, revision: int, drawing: array}
     */
    public function saveDrawing(array $quote, array $data, int $userId, ?int $baseRevision = null, bool $force = false, string $versionSource = ''): array
    {
        $row     = $this->drawings->forQuote((int) $quote['id']);
        $current = (int) ($row['revision'] ?? 0);

        if (!$force && $baseRevision !== null && $baseRevision < $current) {
            return [
                'conflict' => true,
                'revision' => $current,
                'drawing'  => self::decodeDrawing($row['data'] ?? null, $quote['unit_system']),
            ];
        }

        $clean  = self::sanitizeDrawing($data);
        $newRev = $current + 1;
        $json   = json_encode($clean);

        if ($row) {
            $this->drawings->update((int) $row['id'], ['data' => $json, 'revision' => $newRev, 'updated_by' => $userId]);
        } else {
            $this->drawings->insert(['quote_id' => (int) $quote['id'], 'data' => $json, 'revision' => $newRev, 'updated_by' => $userId]);
        }

        $update = ['drawing_revision' => $newRev];
        if (in_array($clean['unitSystem'], ['imperial', 'metric'], true)) {
            $update['unit_system'] = $clean['unitSystem'];
        }
        $this->quotes->update((int) $quote['id'], $update);

        if ($versionSource !== '') {
            $this->versions->insert([
                'quote_id'   => (int) $quote['id'],
                'version'    => $this->versions->nextVersion((int) $quote['id']),
                'revision'   => $newRev,
                'source'     => $versionSource,
                'data'       => $json,
                'created_by' => $userId,
            ]);
        }

        $this->touchRevision($quote);

        return ['conflict' => false, 'revision' => $newRev, 'drawing' => $clean];
    }

    /**
     * Validate the current drawing against the quote's price list.
     */
    public function validateDrawing(array $quote, ?array $drawing = null): array
    {
        $list      = $this->listForQuote($quote);
        $rules     = QuoteCalculator::rules($list['rules'] ?? null);
        $catalog   = $this->pricing->catalog();
        $itemsById = $list ? $this->listItems->mapForList((int) $list['id']) : [];

        if ($drawing === null) {
            $row     = $this->drawings->forQuote((int) $quote['id']);
            $drawing = self::decodeDrawing($row['data'] ?? null, $quote['unit_system']);
        }

        $issues = QuoteCalculator::validate($drawing, $itemsById, $catalog['geometry'], $catalog['unpriced'], $rules);
        return [
            'issues'      => $issues,
            'can_proceed' => !QuoteCalculator::hasErrors($issues),
        ];
    }

    // =========================================================================
    // Bill of quantities (screen 3.2)
    // =========================================================================

    /**
     * The 10-step pipeline of screen 3.2:
     *  1 latest drawing version · 2 active elements · 3 quantities per element
     *  4 linked material · 5 unit · 6 price from the active list · 7 waste & margin
     *  8 create/update rows · 9 totals · 10 save the pricing version.
     *
     * Rows are matched on the drawing element id, so pressing "generate" again
     * updates rows instead of duplicating them. Anything the user edited by hand
     * (price, waste, description, unit, material, inclusion) is preserved.
     */
    public function generateItems(array $quote, int $userId): array
    {
        $quoteId    = (int) $quote['id'];
        $drawingRow = $this->drawings->forQuote($quoteId);
        $drawing    = self::decodeDrawing($drawingRow['data'] ?? null, $quote['unit_system']);
        $list       = $this->listForQuote($quote);
        if (!$list) {
            return ['ok' => false, 'error' => 'no_price_list', 'issues' => []];
        }

        $rules     = QuoteCalculator::rules($list['rules'] ?? null);
        $catalog   = $this->pricing->catalog();
        $itemsById = $this->listItems->mapForList((int) $list['id']);

        $issues = QuoteCalculator::validate($drawing, $itemsById, $catalog['geometry'], $catalog['unpriced'], $rules);
        if (QuoteCalculator::hasErrors($issues)) {
            return ['ok' => false, 'error' => 'invalid_drawing', 'issues' => $issues];
        }

        $elements = array_values(array_filter($drawing['elements'] ?? [], 'is_array'));
        $roomNames = [];
        foreach ($elements as $el) {
            if (($el['type'] ?? '') === 'room') {
                $roomNames[(string) $el['id']] = (string) ($el['label'] ?? '');
            }
        }

        $existing = [];
        foreach ($this->items->where('quote_id', $quoteId)->where('source', 'drawing')->findAll() as $row) {
            $existing[(string) $row['element_uid']] = $row;
        }

        $db = \Config\Database::connect();
        $db->transStart();

        // 1 — snapshot the drawing that this pricing is based on
        $version = $this->versions->nextVersion($quoteId);
        $this->versions->insert([
            'quote_id'   => $quoteId,
            'version'    => $version,
            'revision'   => (int) ($drawingRow['revision'] ?? 0),
            'source'     => 'boq',
            'data'       => json_encode($drawing),
            'created_by' => $userId,
        ]);

        $created = 0;
        $updated = 0;
        $removed = 0;
        $seen    = [];
        $sort    = 0;

        // 2–8
        foreach ($elements as $el) {
            $type = (string) ($el['type'] ?? '');
            if (in_array($type, $catalog['unpriced'], true)) {
                continue;
            }
            $uid = (string) ($el['id'] ?? '');
            $row = $existing[$uid] ?? null;

            $edited = $row ? $this->editedFields($row) : [];
            $item   = $itemsById[(string) ($el['materialId'] ?? '')] ?? null;
            // A material chosen "for this quote only" wins over the drawing's material.
            if ($row && in_array('material', $edited, true) && isset($itemsById[(string) $row['price_list_item_id']])) {
                $item = $itemsById[(string) $row['price_list_item_id']];
            }
            if (!$item) {
                continue;
            }

            $materialChanged = $row && (int) $row['price_list_item_id'] !== (int) $item['id'];
            if ($materialChanged) {
                $edited = array_values(array_diff($edited, ['unit_price', 'waste_pct', 'min_price', 'unit', 'description']));
            }

            $unit = in_array('unit', $edited, true) && $row ? (string) $row['unit'] : (string) $item['unit'];
            $m    = QuoteCalculator::measure($el, $elements, $catalog['geometry']);
            $q    = QuoteCalculator::quantity($m, $unit, (string) ($item['calc_basis'] ?? 'auto'), $rules);
            if (!$q['ok'] && $unit !== $item['unit']) {
                $unit = (string) $item['unit'];
                $edited = array_values(array_diff($edited, ['unit']));
                $q = QuoteCalculator::quantity($m, $unit, (string) ($item['calc_basis'] ?? 'auto'), $rules);
            }
            if (!$q['ok']) {
                continue;
            }
            $seen[$uid] = true;

            $fields = [
                'quote_id'           => $quoteId,
                'source'             => 'drawing',
                'element_uid'        => $uid,
                'element_type'       => $type,
                'element_label'      => $this->elementLabel($el, $catalog['types'], $quote['locale']),
                'room_label'         => $roomNames[(string) ($el['room'] ?? '')] ?? null,
                'price_list_item_id' => (int) $item['id'],
                'name'               => $this->itemName($item, $quote['locale']),
                'unit'               => $unit,
                'geo_qty'            => $q['qty'],
                'calc_breakdown'     => json_encode(QuoteCalculator::breakdown($m, $q, $unit)),
                'sort_order'         => $sort++,
                'deleted_at'         => null,
            ];
            if (!in_array('description', $edited, true)) {
                $fields['description'] = $item['description'];
            }
            if (!in_array('waste_pct', $edited, true)) {
                $fields['waste_pct'] = (float) $item['waste_pct'];
            }
            if (!in_array('min_price', $edited, true)) {
                $fields['min_price'] = (float) $item['min_price'];
            }
            if (!in_array('unit_price', $edited, true)) {
                $factor = $unit === $item['unit'] ? 1.0 : QuoteCalculator::unitFactor($item['unit']) / QuoteCalculator::unitFactor($unit);
                $fields['material_price']        = round((float) $item['material_price'] * $factor, 2);
                $fields['labor_price']           = round((float) $item['labor_price'] * $factor, 2);
                $fields['equipment_price']       = round((float) $item['equipment_price'] * $factor, 2);
                $fields['margin_pct']            = (float) $item['margin_pct'];
                $fields['unit_price']            = round(QuoteCalculator::salePrice($item) * $factor, 2);
                $fields['price_source']          = QuoteCalculator::priceSource($item, $rules, (string) $list['list_type']);
                $fields['price_list_updated_at'] = $item['price_updated_at'];
            }
            // The drawing changed under a manual quantity: flag it, never overwrite it.
            if ($row && $row['qty_override'] !== null && abs((float) $row['geo_qty'] - $q['qty']) > 0.0001) {
                $fields['override_conflict'] = 1;
            }
            $fields['edited_fields'] = json_encode(array_values(array_unique($edited)));

            $merged = array_merge($row ?? ['discount_pct' => 0, 'include_in_quote' => 1, 'qty_override' => null], $fields);
            $line   = QuoteCalculator::line($merged, $rules);
            $fields['qty_final']   = $line['qty_final'];
            $fields['line_total']  = $line['line_total'];
            $fields['min_applied'] = $line['min_applied'] ? 1 : 0;

            if ($row) {
                $this->items->update((int) $row['id'], $fields);
                $updated++;
            } else {
                $fields['uuid']             = Uuid::uuid4()->toString();
                $fields['include_in_quote'] = 1;
                $fields['discount_pct']     = 0;
                $this->items->insert($fields);
                $created++;
            }
        }

        foreach ($existing as $uid => $row) {
            if (!isset($seen[$uid])) {
                $this->items->delete((int) $row['id']);
                $removed++;
            }
        }

        // 9–10
        $this->quotes->update($quoteId, [
            'items_drawing_revision' => (int) ($drawingRow['revision'] ?? 0),
            'items_generated_at'     => date('Y-m-d H:i:s'),
            'price_list_id'          => (int) $list['id'],
        ]);
        $this->touchRevision($quote);
        $totals = $this->recalcTotals($this->quotes->find($quoteId));

        $db->transComplete();

        return [
            'ok'      => true,
            'issues'  => $issues,
            'summary' => [
                'created'        => $created,
                'updated'        => $updated,
                'removed'        => $removed,
                'missing_prices' => $totals['missing_count'],
                'version'        => $version,
            ],
        ];
    }

    /**
     * Add a manual line (standard quotes, labor, equipment…).
     */
    public function addManualItem(array $quote, array $data): array
    {
        $list  = $this->listForQuote($quote);
        $rules = QuoteCalculator::rules($list['rules'] ?? null);
        $item  = null;
        if (!empty($data['price_list_item_id']) && $list) {
            $candidate = $this->listItems->find((int) $data['price_list_item_id']);
            if ($candidate && (int) $candidate['price_list_id'] === (int) $list['id']) {
                $item = $candidate;
            }
        }

        $unit = strtoupper((string) ($data['unit'] ?? ($item['unit'] ?? 'EA')));
        if (!isset(QuoteCalculator::UNITS[$unit])) {
            $unit = 'EA';
        }

        $row = [
            'uuid'               => Uuid::uuid4()->toString(),
            'quote_id'           => (int) $quote['id'],
            'source'             => 'manual',
            'element_type'       => $item['element_type'] ?? null,
            'price_list_item_id' => $item ? (int) $item['id'] : null,
            'name'               => $this->cleanText($data['name'] ?? '') ?: ($item ? $this->itemName($item, $quote['locale']) : 'Item'),
            'description'        => $this->cleanText($data['description'] ?? ($item['description'] ?? '')),
            'unit'               => $unit,
            'geo_qty'            => max(0.0, round((float) ($data['qty'] ?? 1), 4)),
            'waste_pct'          => (float) ($data['waste_pct'] ?? ($item['waste_pct'] ?? 0)),
            'min_price'          => (float) ($data['min_price'] ?? ($item['min_price'] ?? 0)),
            'discount_pct'       => 0,
            'include_in_quote'   => 1,
            'sort_order'         => 10000 + count($this->items->forQuote((int) $quote['id'])),
            'edited_fields'      => json_encode([]),
        ];

        if (isset($data['unit_price']) && $data['unit_price'] !== '' && $data['unit_price'] !== null) {
            $row['unit_price']    = round(max(0.0, (float) $data['unit_price']), 2);
            $row['price_source']  = 'manual';
            $row['edited_fields'] = json_encode(['unit_price']);
        } elseif ($item) {
            $row['material_price']        = (float) $item['material_price'];
            $row['labor_price']           = (float) $item['labor_price'];
            $row['equipment_price']       = (float) $item['equipment_price'];
            $row['margin_pct']            = (float) $item['margin_pct'];
            $row['unit_price']            = round(QuoteCalculator::salePrice($item), 2);
            $row['price_source']          = QuoteCalculator::priceSource($item, $rules, (string) ($list['list_type'] ?? 'standard'));
            $row['price_list_updated_at'] = $item['price_updated_at'];
        } else {
            $row['unit_price']   = 0;
            $row['price_source'] = 'missing';
        }

        $line = QuoteCalculator::line($row, $rules);
        $row['qty_final']   = $line['qty_final'];
        $row['line_total']  = $line['line_total'];
        $row['min_applied'] = $line['min_applied'] ? 1 : 0;

        $id = $this->items->insert($row, true);
        $this->touchRevision($quote);
        $this->recalcTotals($this->quotes->find((int) $quote['id']));

        return $this->items->find($id);
    }

    /**
     * Edit a bill-of-quantities row. Quantities measured from the drawing are
     * not edited here — see overrideQuantity().
     *
     * @return array{ok: bool, error?: string, item?: array}
     */
    public function updateItem(array $quote, array $row, array $data, bool $canApprove): array
    {
        $rules  = $this->rulesForQuote($quote);
        $edited = $this->editedFields($row);
        $update = [];

        if (!empty($data['reset_price'])) {
            $item = $row['price_list_item_id'] ? $this->listItems->withDeleted()->find((int) $row['price_list_item_id']) : null;
            if ($item) {
                $list = $this->listForQuote($quote);
                $update['material_price']        = (float) $item['material_price'];
                $update['labor_price']           = (float) $item['labor_price'];
                $update['equipment_price']       = (float) $item['equipment_price'];
                $update['margin_pct']            = (float) $item['margin_pct'];
                $update['unit_price']            = round(QuoteCalculator::salePrice($item), 2);
                $update['price_source']          = QuoteCalculator::priceSource($item, $rules, (string) ($list['list_type'] ?? 'standard'));
                $update['price_list_updated_at'] = $item['price_updated_at'];
                $edited = array_values(array_diff($edited, ['unit_price']));
            }
        } elseif (array_key_exists('unit_price', $data)) {
            $update['unit_price']   = round(max(0.0, (float) $data['unit_price']), 2);
            $update['price_source'] = $update['unit_price'] > 0 ? 'manual' : 'missing';
            $edited[] = 'unit_price';
        }

        if (array_key_exists('waste_pct', $data)) {
            $update['waste_pct'] = max(0.0, min(1000.0, (float) $data['waste_pct']));
            $edited[] = 'waste_pct';
        }
        if (array_key_exists('discount_pct', $data)) {
            $update['discount_pct'] = max(0.0, min(100.0, (float) $data['discount_pct']));
            $edited[] = 'discount_pct';
        }
        if (array_key_exists('min_price', $data)) {
            $update['min_price'] = max(0.0, (float) $data['min_price']);
            $edited[] = 'min_price';
        }
        foreach (['description', 'client_note'] as $field) {
            if (array_key_exists($field, $data)) {
                $update[$field] = $this->cleanText($data[$field], 5000);
                $edited[] = $field;
            }
        }
        if (array_key_exists('include_in_quote', $data)) {
            $update['include_in_quote'] = QuoteCalculator::truthy($data['include_in_quote']) ? 1 : 0;
            $edited[] = 'include_in_quote';
        }
        if (array_key_exists('name', $data) && $row['source'] === 'manual') {
            $name = $this->cleanText($data['name'], 255);
            if ($name !== '') {
                $update['name'] = $name;
            }
        }
        if (array_key_exists('qty', $data)) {
            if ($row['source'] !== 'manual') {
                return ['ok' => false, 'error' => 'qty_requires_override'];
            }
            $update['geo_qty'] = max(0.0, round((float) $data['qty'], 4));
        }

        if (array_key_exists('unit', $data)) {
            $newUnit = strtoupper((string) $data['unit']);
            if (!isset(QuoteCalculator::UNITS[$newUnit])) {
                return ['ok' => false, 'error' => 'invalid_unit'];
            }
            if ($newUnit !== strtoupper((string) $row['unit'])) {
                $oldDim = QuoteCalculator::unitDimension($row['unit']);
                $newDim = QuoteCalculator::unitDimension($newUnit);
                if ($row['source'] === 'drawing') {
                    if (!$canApprove) {
                        return ['ok' => false, 'error' => 'unit_locked'];
                    }
                    if ($oldDim !== $newDim) {
                        return ['ok' => false, 'error' => 'unit_dimension_mismatch'];
                    }
                }
                // Same dimension: convert the quantity and the price with it.
                if ($oldDim === $newDim && !in_array($newDim, ['count', 'time'], true)) {
                    $ratio = QuoteCalculator::unitFactor($newUnit) / QuoteCalculator::unitFactor($row['unit']);
                    $update['geo_qty'] = round((float) ($update['geo_qty'] ?? $row['geo_qty']) * $ratio, 4);
                    if ($row['qty_override'] !== null) {
                        $update['qty_override'] = round((float) $row['qty_override'] * $ratio, 4);
                    }
                    if (!array_key_exists('unit_price', $data)) {
                        $update['unit_price'] = round((float) $row['unit_price'] / $ratio, 2);
                        foreach (['material_price', 'labor_price', 'equipment_price'] as $p) {
                            $update[$p] = round((float) $row[$p] / $ratio, 2);
                        }
                    }
                }
                $update['unit'] = $newUnit;
                $edited[] = 'unit';
            }
        }

        $update['edited_fields'] = json_encode(array_values(array_unique($edited)));
        $merged = array_merge($row, $update);
        $line   = QuoteCalculator::line($merged, $rules);
        $update['qty_final']   = $line['qty_final'];
        $update['line_total']  = $line['line_total'];
        $update['min_applied'] = $line['min_applied'] ? 1 : 0;

        $this->items->update((int) $row['id'], $update);
        $this->touchRevision($quote);
        $this->recalcTotals($this->quotes->find((int) $quote['id']));

        return ['ok' => true, 'item' => $this->items->find((int) $row['id'])];
    }

    /**
     * Manually override a quantity measured from the drawing ("change only in
     * the quote"). The original, new value, user, date and reason are kept.
     * Passing qty = null restores the measured quantity.
     */
    public function overrideQuantity(array $quote, array $row, $qty, string $reason, object $user): array
    {
        $rules = $this->rulesForQuote($quote);
        if ($qty === null || $qty === '') {
            $update = ['qty_override' => null, 'override_meta' => null, 'override_conflict' => 0];
        } else {
            $userRow = (new UsersModel())->find((int) $user->user_id) ?? [];
            $update  = [
                'qty_override'      => max(0.0, round((float) $qty, 4)),
                'override_conflict' => 0,
                'override_meta'     => json_encode([
                    'original'  => (float) $row['geo_qty'],
                    'new'       => max(0.0, round((float) $qty, 4)),
                    'user_id'   => (int) $user->user_id,
                    'user_name' => trim(($userRow['first_name'] ?? '') . ' ' . ($userRow['last_name'] ?? '')),
                    'at'        => date('c'),
                    'reason'    => $this->cleanText($reason, 1000),
                ]),
            ];
        }

        $line = QuoteCalculator::line(array_merge($row, $update), $rules);
        $update['qty_final']   = $line['qty_final'];
        $update['line_total']  = $line['line_total'];
        $update['min_applied'] = $line['min_applied'] ? 1 : 0;

        $this->items->update((int) $row['id'], $update);
        $this->touchRevision($quote);
        $this->recalcTotals($this->quotes->find((int) $quote['id']));

        return $this->items->find((int) $row['id']);
    }

    /**
     * Pick another material for a row — for this quote only, or in the drawing too.
     *
     * @return array{ok: bool, error?: string, item?: array}
     */
    public function changeMaterial(array $quote, array $row, int $newItemId, bool $updateDrawing, int $userId): array
    {
        $list = $this->listForQuote($quote);
        $item = $this->listItems->find($newItemId);
        if (!$list || !$item || (int) $item['price_list_id'] !== (int) $list['id']) {
            return ['ok' => false, 'error' => 'material_not_found'];
        }
        if ($row['source'] === 'drawing' && $row['element_type'] && $item['element_type'] !== $row['element_type']) {
            return ['ok' => false, 'error' => 'material_wrong_element'];
        }

        $rules  = QuoteCalculator::rules($list['rules'] ?? null);
        $edited = array_values(array_diff($this->editedFields($row), ['unit_price', 'waste_pct', 'min_price', 'unit', 'description', 'material']));
        $update = [
            'price_list_item_id'    => (int) $item['id'],
            'name'                  => $this->itemName($item, $quote['locale']),
            'description'           => $item['description'],
            'unit'                  => $item['unit'],
            'waste_pct'             => (float) $item['waste_pct'],
            'min_price'             => (float) $item['min_price'],
            'material_price'        => (float) $item['material_price'],
            'labor_price'           => (float) $item['labor_price'],
            'equipment_price'       => (float) $item['equipment_price'],
            'margin_pct'            => (float) $item['margin_pct'],
            'unit_price'            => round(QuoteCalculator::salePrice($item), 2),
            'price_source'          => QuoteCalculator::priceSource($item, $rules, (string) $list['list_type']),
            'price_list_updated_at' => $item['price_updated_at'],
        ];

        if ($row['source'] === 'drawing') {
            $drawingRow = $this->drawings->forQuote((int) $quote['id']);
            $drawing    = self::decodeDrawing($drawingRow['data'] ?? null, $quote['unit_system']);
            $catalog    = $this->pricing->catalog();
            $element    = null;
            foreach ($drawing['elements'] as $i => $el) {
                if ((string) ($el['id'] ?? '') === (string) $row['element_uid']) {
                    $element = $el;
                    if ($updateDrawing) {
                        $drawing['elements'][$i]['materialId'] = (int) $item['id'];
                    }
                }
            }
            if (!$element) {
                return ['ok' => false, 'error' => 'element_not_found'];
            }

            $m = QuoteCalculator::measure($element, $drawing['elements'], $catalog['geometry']);
            $q = QuoteCalculator::quantity($m, (string) $item['unit'], (string) ($item['calc_basis'] ?? 'auto'), $rules);
            if (!$q['ok']) {
                return ['ok' => false, 'error' => 'unit_incompatible'];
            }
            $update['geo_qty']        = $q['qty'];
            $update['calc_breakdown'] = json_encode(QuoteCalculator::breakdown($m, $q, (string) $item['unit']));
            if ($row['qty_override'] !== null) {
                $update['override_conflict'] = 1;
            }

            if ($updateDrawing) {
                $wasInSync = (int) $quote['items_drawing_revision'] === (int) ($drawingRow['revision'] ?? 0);
                $saved     = $this->saveDrawing($quote, $drawing, $userId, null, true);
                if ($wasInSync) {
                    $this->quotes->update((int) $quote['id'], ['items_drawing_revision' => $saved['revision']]);
                }
                // saveDrawing() may already have opened a new revision.
                $quote = $this->quotes->find((int) $quote['id']);
            } else {
                $edited[] = 'material';
            }
        }

        $update['edited_fields'] = json_encode(array_values(array_unique($edited)));
        $line = QuoteCalculator::line(array_merge($row, $update), $rules);
        $update['qty_final']   = $line['qty_final'];
        $update['line_total']  = $line['line_total'];
        $update['min_applied'] = $line['min_applied'] ? 1 : 0;

        $this->items->update((int) $row['id'], $update);
        $this->touchRevision($quote);
        $this->recalcTotals($this->quotes->find((int) $quote['id']));

        return ['ok' => true, 'item' => $this->items->find((int) $row['id'])];
    }

    /**
     * Save a price entered on the quantities screen into the organization's
     * price list, so future quotes use it too.
     *
     * @return array{ok: bool, error?: string, item?: array}
     */
    public function savePriceToList(array $quote, array $row, float $unitPrice): array
    {
        $list = $this->listForQuote($quote);
        if (!$list || $list['scope'] !== 'organization') {
            return ['ok' => false, 'error' => 'system_list_readonly'];
        }
        $item = $row['price_list_item_id'] ? $this->listItems->find((int) $row['price_list_item_id']) : null;
        if (!$item || (int) $item['price_list_id'] !== (int) $list['id']) {
            return ['ok' => false, 'error' => 'material_not_found'];
        }

        // Keep the item's margin: store the cost that produces this sale price.
        $unitPrice = max(0.0, $unitPrice);
        $cost      = $unitPrice / (1 + (float) $item['margin_pct'] / 100);
        $this->listItems->update((int) $item['id'], [
            'material_price'   => round($cost, 2),
            'labor_price'      => 0,
            'equipment_price'  => 0,
            'price_updated_at' => date('Y-m-d H:i:s'),
        ]);

        return $this->updateItem($quote, $row, ['reset_price' => true], true);
    }

    /**
     * Price the quote with another list. Drawing materials are re-mapped onto
     * the new list's items; anything that cannot be matched loses its material
     * and is reported so the user can pick one.
     */
    public function switchPriceList(array $quote, array $newList, int $userId): array
    {
        $oldList = $this->listForQuote($quote);
        $oldItems = $oldList ? $this->listItems->withDeleted()->where('price_list_id', (int) $oldList['id'])->findAll() : [];
        $newItems = $this->listItems->forList((int) $newList['id']);
        $map      = $this->pricing->mapItems($oldItems, $newItems);

        $drawingRow = $this->drawings->forQuote((int) $quote['id']);
        $drawing    = self::decodeDrawing($drawingRow['data'] ?? null, $quote['unit_system']);
        $unmatched  = 0;
        foreach ($drawing['elements'] as $i => $el) {
            if (!isset($el['materialId'])) {
                continue;
            }
            $newId = $map[(int) $el['materialId']] ?? null;
            if ($newId) {
                $drawing['elements'][$i]['materialId'] = $newId;
            } else {
                unset($drawing['elements'][$i]['materialId']);
                $unmatched++;
            }
        }

        $this->quotes->update((int) $quote['id'], [
            'price_list_id' => (int) $newList['id'],
            'currency'      => $newList['currency'],
            'tax_label'     => $newList['tax_label'],
            'tax_rate'      => $newList['tax_rate'],
        ]);
        $this->saveDrawing($this->quotes->find((int) $quote['id']), $drawing, $userId, null, true);

        // Manual rows follow the new list too (unless their price was typed by hand).
        foreach ($this->items->where('quote_id', (int) $quote['id'])->where('source', 'manual')->findAll() as $row) {
            if (!$row['price_list_item_id']) {
                continue;
            }
            $newId = $map[(int) $row['price_list_item_id']] ?? null;
            if (!$newId) {
                $this->items->update((int) $row['id'], ['price_list_item_id' => null]);
                continue;
            }
            $this->items->update((int) $row['id'], ['price_list_item_id' => $newId]);
            if (!in_array('unit_price', $this->editedFields($row), true)) {
                $this->updateItem($this->quotes->find((int) $quote['id']), $this->items->find((int) $row['id']), ['reset_price' => true], true);
            }
        }

        $fresh  = $this->quotes->find((int) $quote['id']);
        $result = ['unmatched_materials' => $unmatched, 'regenerated' => false, 'issues' => []];
        if ($this->items->where('quote_id', (int) $quote['id'])->where('source', 'drawing')->countAllResults() > 0) {
            $gen = $this->generateItems($fresh, $userId);
            $result['regenerated'] = $gen['ok'];
            $result['issues']      = $gen['issues'] ?? [];
        } else {
            $this->recalcTotals($fresh);
        }
        return $result;
    }

    /**
     * Recalculate every line and the quote totals from the stored rows.
     */
    public function recalcTotals(array $quote): array
    {
        $rules = $this->rulesForQuote($quote);
        $rows  = $this->items->forQuote((int) $quote['id']);
        foreach ($rows as &$row) {
            $line = QuoteCalculator::line($row, $rules);
            if (abs($line['line_total'] - (float) $row['line_total']) > 0.004 || abs($line['qty_final'] - (float) $row['qty_final']) > 0.00001) {
                $this->items->update((int) $row['id'], [
                    'qty_final'   => $line['qty_final'],
                    'line_total'  => $line['line_total'],
                    'min_applied' => $line['min_applied'] ? 1 : 0,
                ]);
            }
            $row['line_total'] = $line['line_total'];
        }
        unset($row);

        $totals = QuoteCalculator::totals($rows, (float) $quote['tax_rate'], $rules);
        $this->quotes->update((int) $quote['id'], [
            'subtotal'   => $totals['subtotal'],
            'tax_amount' => $totals['tax_amount'],
            'total'      => $totals['total'],
        ]);
        return $totals;
    }

    /** True when rows were calculated from an older drawing than the current one. */
    public function drawingOutOfDate(array $quote): bool
    {
        $hasRows = $this->items->where('quote_id', (int) $quote['id'])->where('source', 'drawing')->countAllResults() > 0;
        return $hasRows && (int) $quote['items_drawing_revision'] < (int) $quote['drawing_revision'];
    }

    /** Included rows that still have no price. */
    public function missingPriceCount(array $quote): int
    {
        return $this->items->where('quote_id', (int) $quote['id'])
            ->where('include_in_quote', 1)
            ->where('price_source', 'missing')
            ->countAllResults();
    }

    public function totalsFor(array $quote): array
    {
        return QuoteCalculator::totals($this->items->forQuote((int) $quote['id']), (float) $quote['tax_rate'], $this->rulesForQuote($quote));
    }

    // =========================================================================
    // Loading and presentation
    // =========================================================================

    public function listForQuote(array $quote): ?array
    {
        if (!empty($quote['price_list_id'])) {
            $list = $this->pricing->findList((int) $quote['price_list_id'], true);
            if ($list) {
                return $list;
            }
        }
        return $this->pricing->activeList($quote['organization_id'] !== null ? (int) $quote['organization_id'] : null);
    }

    public function rulesForQuote(array $quote): array
    {
        $list = $this->listForQuote($quote);
        return QuoteCalculator::rules($list['rules'] ?? null);
    }

    public function loadFull(array $quote): array
    {
        $drawingRow = $this->drawings->forQuote((int) $quote['id']);
        $list       = $this->listForQuote($quote);
        $rows       = $this->items->forQuote((int) $quote['id']);
        $rules      = QuoteCalculator::rules($list['rules'] ?? null);
        $totals     = QuoteCalculator::totals($rows, (float) $quote['tax_rate'], $rules);

        $hasDrawingRows = false;
        foreach ($rows as $row) {
            if ($row['source'] === 'drawing') {
                $hasDrawingRows = true;
                break;
            }
        }

        return [
            'quote'               => $this->presentQuote($quote),
            'drawing'             => [
                'data'     => self::decodeDrawing($drawingRow['data'] ?? null, $quote['unit_system']),
                'revision' => (int) ($drawingRow['revision'] ?? 0),
            ],
            'items'               => array_map([$this, 'presentItem'], $rows),
            'totals'              => $totals,
            'drawing_out_of_date' => $hasDrawingRows && (int) $quote['items_drawing_revision'] < (int) ($drawingRow['revision'] ?? 0),
            'price_list'          => $list ? $this->pricing->presentList($list) : null,
            'price_list_items'    => $list ? $this->pricing->presentItems((int) $list['id']) : [],
            'element_types'       => $this->pricing->catalog()['types'],
            'attachments'         => array_map([$this, 'presentAttachment'], $this->attachments->forQuote((int) $quote['id'])),
        ];
    }

    public function presentQuote(array $q): array
    {
        $out = $q;
        foreach (['id', 'user_id', 'quote_number', 'revision', 'price_list_id', 'drawing_revision', 'items_drawing_revision', 'finalized_by', 'source_quote_id'] as $k) {
            $out[$k] = $q[$k] !== null ? (int) $q[$k] : null;
        }
        $out['organization_id'] = $q['organization_id'] !== null ? (int) $q['organization_id'] : null;
        foreach (['tax_rate', 'subtotal', 'tax_amount', 'total'] as $k) {
            $out[$k] = (float) $q[$k];
        }
        $out['finalized_with_missing_prices'] = (int) $q['finalized_with_missing_prices'] === 1;
        $out['number_display']                = '#' . $q['quote_number'];
        $out['is_signed']                     = !empty($q['signed_at']);
        unset($out['signed_ip']);
        return $out;
    }

    public function presentItem(array $row): array
    {
        $out = $row;
        foreach (['id', 'quote_id', 'price_list_item_id', 'sort_order'] as $k) {
            $out[$k] = $row[$k] !== null ? (int) $row[$k] : null;
        }
        foreach (['geo_qty', 'material_price', 'labor_price', 'equipment_price', 'waste_pct', 'margin_pct', 'unit_price', 'discount_pct', 'min_price', 'qty_final', 'line_total'] as $k) {
            $out[$k] = (float) $row[$k];
        }
        $out['qty_override']      = $row['qty_override'] !== null ? (float) $row['qty_override'] : null;
        $out['override_conflict'] = (int) $row['override_conflict'] === 1;
        $out['include_in_quote']  = (int) $row['include_in_quote'] === 1;
        $out['min_applied']       = (int) $row['min_applied'] === 1;
        $out['calc_breakdown']    = $row['calc_breakdown'] ? json_decode($row['calc_breakdown'], true) : null;
        $out['override_meta']     = $row['override_meta'] ? json_decode($row['override_meta'], true) : null;
        $out['edited_fields']     = $this->editedFields($row);
        $out['unit_locked']       = $row['source'] === 'drawing';
        return $out;
    }

    public function presentAttachment(array $a): array
    {
        return [
            'id'         => (int) $a['id'],
            'uuid'       => $a['uuid'],
            'kind'       => $a['kind'],
            'path'       => $a['path'],
            'url'        => base_url(ltrim($a['path'], '/')),
            'meta'       => $a['meta'] ? json_decode($a['meta'], true) : null,
            'sort_order' => (int) $a['sort_order'],
        ];
    }

    // =========================================================================
    // Helpers
    // =========================================================================

    public function editedFields(array $row): array
    {
        $decoded = json_decode((string) ($row['edited_fields'] ?? '[]'), true);
        return is_array($decoded) ? array_values(array_filter($decoded, 'is_string')) : [];
    }

    public function itemName(array $item, ?string $locale): string
    {
        if ($locale === 'he' && !empty($item['name_he'])) {
            return (string) $item['name_he'];
        }
        return (string) $item['name_en'];
    }

    private function elementLabel(array $el, array $types, ?string $locale): string
    {
        if (!empty($el['label'])) {
            return (string) $el['label'];
        }
        foreach ($types as $t) {
            if ($t['code'] === ($el['type'] ?? '')) {
                return (string) (($locale === 'he' && $t['name_he']) ? $t['name_he'] : $t['name_en']);
            }
        }
        return ucfirst((string) ($el['type'] ?? ''));
    }

    private function pickHeader(array $data, bool $onlyPresent = false): array
    {
        $out = [];
        foreach (self::HEADER_FIELDS as $field) {
            if (!array_key_exists($field, $data)) {
                continue;
            }
            $value = $data[$field];
            switch ($field) {
                case 'locale':
                    if (in_array($value, self::LOCALES, true)) {
                        $out[$field] = $value;
                    }
                    break;
                case 'unit_system':
                    if (in_array($value, ['imperial', 'metric'], true)) {
                        $out[$field] = $value;
                    }
                    break;
                case 'tax_rate':
                    $out[$field] = max(0.0, min(100.0, (float) $value));
                    break;
                case 'currency':
                    $cur = strtoupper(substr((string) $value, 0, 3));
                    if (preg_match('/^[A-Z]{3}$/', $cur)) {
                        $out[$field] = $cur;
                    }
                    break;
                case 'structure_image':
                    $out[$field] = is_string($value) && $value !== '' ? $value : null;
                    break;
                default:
                    if (in_array($field, self::DATE_FIELDS, true)) {
                        $out[$field] = $this->cleanDate($value);
                    } else {
                        $clean       = $this->cleanText($value, in_array($field, ['terms', 'notes', 'purpose', 'structure_description'], true) ? 10000 : 1000);
                        $out[$field] = $clean === '' ? null : $clean;
                    }
            }
        }
        return $out;
    }

    private function cleanText($value, int $max = 1000): string
    {
        if ($value === null || !is_scalar($value)) {
            return '';
        }
        return mb_substr(trim(strip_tags((string) $value)), 0, $max);
    }

    private function cleanDate($value): ?string
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }
        $ts = strtotime($value);
        return $ts === false ? null : date('Y-m-d', $ts);
    }
}

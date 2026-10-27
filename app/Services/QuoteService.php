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
    protected QuoteAttachmentService $attachmentFiles;
    protected QuotePricingService $pricing;

    public function __construct(?QuotePricingService $pricing = null)
    {
        $this->quotes          = new QuoteModel();
        $this->drawings        = new QuoteDrawingModel();
        $this->versions        = new QuoteDrawingVersionModel();
        $this->items           = new QuoteItemModel();
        $this->listItems       = new PriceListItemModel();
        $this->attachments     = new QuoteAttachmentModel();
        $this->attachmentFiles = new QuoteAttachmentService($this->attachments);
        $this->pricing         = $pricing ?? new QuotePricingService();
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
            'unit_system'     => QuoteCalculator::normalizeUnitSystem($header['unit_system'] ?? ($list['unit_system'] ?? null)),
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
     *
     * The unit system is a project-wide setting, so changing it here is pushed
     * through the drawing and the bill of quantities at once — see
     * applyUnitSystem(). Nothing is left half imperial and half metric.
     */
    public function updateHeader(array $quote, array $data): array
    {
        $update = $this->pickHeader($data, true);
        if ($update === []) {
            return $quote;
        }

        $newUnitSystem = null;
        if (array_key_exists('unit_system', $update)) {
            $wanted = QuoteCalculator::normalizeUnitSystem($update['unit_system']);
            if ($wanted !== QuoteCalculator::normalizeUnitSystem($quote['unit_system'] ?? null)) {
                $newUnitSystem = $wanted;
            }
            $update['unit_system'] = $wanted;
        }

        $newLocale = null;
        if (array_key_exists('locale', $update) && $update['locale'] !== ($quote['locale'] ?? null)) {
            $newLocale = (string) $update['locale'];
        }

        $this->quotes->update((int) $quote['id'], $update);
        $this->touchRevision($quote);

        if ($newLocale !== null) {
            // Names only — nothing about the money changes with the language.
            $this->applyLocale($this->quotes->find((int) $quote['id']), $newLocale);
        }

        if ($newUnitSystem !== null) {
            // Recalculates the totals itself once every line has been converted.
            $this->applyUnitSystem($this->quotes->find((int) $quote['id']), $newUnitSystem);
        } elseif (array_key_exists('tax_rate', $update)) {
            $this->recalcTotals($this->quotes->find((int) $quote['id']));
        }
        return $this->quotes->find((int) $quote['id']);
    }

    /**
     * Push the quote's unit system through the whole project.
     *
     * The drawing is deliberately an explicit no-op: its geometry is stored in
     * metres whatever the setting says, so only the `unitSystem` flag that
     * decides how lengths are shown and typed is rewritten. Not one coordinate
     * is touched and no stored number is reinterpreted, so an existing drawing
     * can never be corrupted by flipping the setting.
     *
     * Bill-of-quantities rows DO carry a unit, so a row priced in the other
     * system's unit is converted: the quantity, the manual override and the
     * unit price (with its cost parts) move together, which leaves the line
     * total exactly where it was — 100 SF at $2 becomes 9.29 m² at $21.53.
     *
     * @return array{drawing: bool, items: int}
     */
    /**
     * Re-reads the catalogue names when the document's language changes.
     *
     * A line's name is copied from the catalogue when quantities are generated,
     * so a quote switched to Hebrew afterwards kept the English names until it
     * was regenerated — what the client saw as material names being "pulled
     * from the data in English". A line the user typed or renamed by hand is
     * their wording and is never touched.
     *
     * @return int how many lines were renamed
     */
    public function applyLocale(array $quote, string $locale): int
    {
        $locale  = in_array($locale, self::LOCALES, true) ? $locale : 'en';
        $renamed = 0;

        foreach ($this->items->forQuote((int) $quote['id']) as $row) {
            if (($row['source'] ?? '') !== 'drawing') {
                continue;
            }
            if (in_array('name', $this->editedFields($row), true)) {
                continue;
            }

            $listItemId = (int) ($row['price_list_item_id'] ?? 0);
            if ($listItemId <= 0) {
                continue;
            }

            $catalogItem = $this->listItems->find($listItemId);
            if (!$catalogItem) {
                continue;
            }

            $name = $this->itemName($catalogItem, $locale);
            if ($name === '' || $name === (string) ($row['name'] ?? '')) {
                continue;
            }

            $this->items->update((int) $row['id'], ['name' => $name]);
            $renamed++;
        }

        return $renamed;
    }

    public function applyUnitSystem(array $quote, ?string $unitSystem = null): array
    {
        $system = QuoteCalculator::normalizeUnitSystem($unitSystem ?? ($quote['unit_system'] ?? null));
        $rules  = $this->rulesForQuote($quote);

        $drawingChanged = false;
        $row            = $this->drawings->forQuote((int) $quote['id']);
        if ($row) {
            $stored = json_decode((string) ($row['data'] ?? ''), true);
            if (!is_array($stored) || ($stored['unitSystem'] ?? null) !== $system) {
                // decodeDrawing() forces the quote's system onto the stored data.
                $this->drawings->update((int) $row['id'], [
                    'data' => json_encode(self::decodeDrawing($row['data'] ?? null, $system)),
                ]);
                $drawingChanged = true;
            }
        }

        $converted = 0;
        foreach ($this->items->forQuote((int) $quote['id']) as $item) {
            $from = strtoupper((string) $item['unit']);
            $to   = QuoteCalculator::unitForSystem($from, $system);
            if ($to === $from) {
                continue;
            }
            $ratio = QuoteCalculator::unitRatio($from, $to);
            if ($ratio <= 0) {
                continue;
            }

            $update = ['unit' => $to, 'geo_qty' => round((float) $item['geo_qty'] * $ratio, 4)];
            if ($item['qty_override'] !== null) {
                $update['qty_override'] = round((float) $item['qty_override'] * $ratio, 4);
            }
            foreach (['unit_price', 'material_price', 'labor_price', 'equipment_price'] as $field) {
                $update[$field] = round((float) $item[$field] / $ratio, 2);
            }
            if (!empty($item['calc_breakdown'])) {
                $breakdown = json_decode((string) $item['calc_breakdown'], true);
                if (is_array($breakdown)) {
                    $breakdown['unit'] = $to;
                    if (isset($breakdown['qty'])) {
                        $breakdown['qty'] = round((float) $breakdown['qty'] * $ratio, 4);
                    }
                    $update['calc_breakdown'] = json_encode($breakdown);
                }
            }
            // The audit trail of a manual quantity must read in the new unit too.
            if (!empty($item['override_meta'])) {
                $meta = json_decode((string) $item['override_meta'], true);
                if (is_array($meta)) {
                    foreach (['original', 'new'] as $field) {
                        if (isset($meta[$field]) && is_numeric($meta[$field])) {
                            $meta[$field] = round((float) $meta[$field] * $ratio, 4);
                        }
                    }
                    $update['override_meta'] = json_encode($meta);
                }
            }

            $line                  = QuoteCalculator::line(array_merge($item, $update), $rules);
            $update['qty_final']   = $line['qty_final'];
            $update['line_total']  = $line['line_total'];
            $update['min_applied'] = $line['min_applied'] ? 1 : 0;

            $this->items->update((int) $item['id'], $update);
            $converted++;
        }

        $this->recalcTotals($this->quotes->find((int) $quote['id']));

        return ['drawing' => $drawingChanged, 'items' => $converted];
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

    public static function emptyDrawing(?string $unitSystem = null): array
    {
        return [
            'version'    => 1,
            'unitSystem' => QuoteCalculator::normalizeUnitSystem($unitSystem),
            'elements'   => [],
            'notes'      => [],
            'meta'       => [],
        ];
    }

    /**
     * Read a stored drawing. The quote row owns the unit system, so when one is
     * passed it replaces whatever flag the stored JSON happens to carry — that
     * is the whole fix for "the setting is half applied": a drawing saved under
     * the old setting is shown in the quote's system from now on. The geometry
     * is in metres either way, so nothing is converted or reinterpreted.
     */
    public static function decodeDrawing(?string $json, ?string $unitSystem = null): array
    {
        $data = $json ? json_decode($json, true) : null;
        if (!is_array($data)) {
            return self::emptyDrawing($unitSystem);
        }
        $out = array_merge(self::emptyDrawing($unitSystem), $data);
        $out['unitSystem'] = $unitSystem !== null
            ? QuoteCalculator::normalizeUnitSystem($unitSystem)
            : QuoteCalculator::normalizeUnitSystem($out['unitSystem'] ?? null);
        return $out;
    }

    /**
     * Keep only known fields with sane types before a drawing is stored.
     * $unitSystem (the quote row's) wins over whatever the client sent.
     */
    public static function sanitizeDrawing(array $data, ?string $unitSystem = null): array
    {
        $out = self::emptyDrawing($unitSystem ?? ($data['unitSystem'] ?? null));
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
                // Where AR geometry came from (client's spec, sections 10-14):
                // a closing wall completed rather than measured, an open
                // outline (no floor area), corners calculated from two walls,
                // and a wall height that is the default, not measured.
                if (in_array($el['meta']['geometry'] ?? null, ['measured', 'completed'], true)) {
                    $meta['geometry'] = $el['meta']['geometry'];
                }
                if (in_array($el['meta']['outline'] ?? null, ['open', 'closed'], true)) {
                    $meta['outline'] = $el['meta']['outline'];
                }
                if (in_array($el['meta']['height_source'] ?? null, ['default', 'entered', 'measured'], true)) {
                    $meta['height_source'] = $el['meta']['height_source'];
                }
                // Height above the floor of a window sill, door or outlet, as measured by AR.
                if (isset($el['meta']['elevation_m']) && is_numeric($el['meta']['elevation_m'])) {
                    $meta['elevation_m'] = round(max(0.0, min(10.0, (float) $el['meta']['elevation_m'])), 3);
                }
                if (isset($el['meta']['computed_points']) && is_array($el['meta']['computed_points'])) {
                    $computed = [];
                    foreach (array_slice($el['meta']['computed_points'], 0, 40) as $p) {
                        if (is_array($p) && isset($p[0], $p[1]) && is_numeric($p[0]) && is_numeric($p[1])) {
                            $computed[] = [round((float) $p[0], 4), round((float) $p[1], 4)];
                        }
                    }
                    if ($computed) {
                        $meta['computed_points'] = $computed;
                    }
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
            // What each AR room scan measured (vue/src/utils/arScanner.js
            // roomScanMeta), so a measured room stays traceable to its scan.
            if (isset($data['meta']['ar_scans']) && is_array($data['meta']['ar_scans'])) {
                $scans = [];
                foreach (array_slice(array_values(array_filter($data['meta']['ar_scans'], 'is_array')), -20) as $scan) {
                    $num     = static fn($k) => isset($scan[$k]) && is_numeric($scan[$k]) ? round((float) $scan[$k], 3) : null;
                    $scans[] = [
                        'source'                => 'ar_room_scan',
                        'method'                => in_array($scan['method'] ?? null, ['arcore_planes', 'arcore_manual_corners', 'arkit'], true) ? $scan['method'] : null,
                        'confidence'            => $num('confidence') !== null ? max(0.0, min(1.0, $num('confidence'))) : null,
                        'corners'               => (int) ($scan['corners'] ?? 0),
                        'openings'              => (int) ($scan['openings'] ?? 0),
                        'points'                => (int) ($scan['points'] ?? 0),
                        'squared'               => !empty($scan['squared']),
                        'square_requested'      => !empty($scan['square_requested']),
                        'computed_corners'      => (int) ($scan['computed_corners'] ?? 0),
                        'closed'                => !array_key_exists('closed', $scan) || !empty($scan['closed']),
                        'height_source'         => ($scan['height_source'] ?? '') === 'entered' ? 'entered' : 'default',
                        'wall_height_m'         => $num('wall_height_m'),
                        'device_supports_depth' => !empty($scan['device_supports_depth']),
                        'scanned_at'            => $txt($scan['scanned_at'] ?? '', 40),
                    ];
                }
                $meta['ar_scans'] = $scans;
            }
            // What the AI identified in the site photos (AiTakeoffService::applyFindings).
            if (isset($data['meta']['findings']) && is_array($data['meta']['findings'])) {
                $findings = [];
                foreach (array_slice(array_values(array_filter($data['meta']['findings'], 'is_array')), 0, 60) as $f) {
                    $type = preg_replace('/[^a-z_]/', '', strtolower((string) ($f['type'] ?? '')));
                    if ($type === '') {
                        continue;
                    }
                    $findings[] = array_filter([
                        'type'       => substr($type, 0, 30),
                        'count'      => max(1, min(200, (int) ($f['count'] ?? 1))),
                        'room'       => $txt($f['room'] ?? '', 120),
                        'text'       => $txt($f['text'] ?? '', 300),
                        'confidence' => isset($f['confidence']) && is_numeric($f['confidence']) ? round(max(0.0, min(1.0, (float) $f['confidence'])), 3) : null,
                    ], static fn($v) => $v !== null && $v !== '');
                }
                $meta['findings'] = $findings;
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

        // The quote row owns the unit system: a drawing save can never change it
        // (that is what used to leave a quote half imperial and half metric).
        $clean  = self::sanitizeDrawing($data, $quote['unit_system'] ?? null);
        $newRev = $current + 1;
        $json   = json_encode($clean);

        if ($row) {
            $this->drawings->update((int) $row['id'], ['data' => $json, 'revision' => $newRev, 'updated_by' => $userId]);
        } else {
            $this->drawings->insert(['quote_id' => (int) $quote['id'], 'data' => $json, 'revision' => $newRev, 'updated_by' => $userId]);
        }

        $this->quotes->update((int) $quote['id'], ['drawing_revision' => $newRev]);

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
    /** The quote's drawing as it is stored now. */
    public function currentDrawing(array $quote): array
    {
        $row = $this->drawings->forQuote((int) $quote['id']);
        return self::decodeDrawing($row['data'] ?? null, $quote['unit_system']);
    }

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
            'issues'       => $issues,
            'can_proceed'  => !QuoteCalculator::hasErrors($issues),
            // Errors normally block the quantities screen; all but "nothing has
            // been drawn" can be approved by hand instead (screen 3.1).
            'can_override' => QuoteCalculator::hasErrors($issues) && !QuoteCalculator::hasHardErrors($issues),
        ];
    }

    // =========================================================================
    // Bill of quantities (screen 3.2)
    // =========================================================================

    /**
     * The 10-step pipeline of screen 3.2:
     *  1 latest drawing version · 2 active elements · 3 quantities per element
     *  4 linked material · 5 unit · 6 price from the active list · 7 waste & margin
     *  8 merge identical lines and create/update rows · 9 totals · 10 save the
     *  pricing version.
     *
     * Rows are matched on the drawing element id, so pressing "generate" again
     * updates rows instead of duplicating them. Anything the user edited by hand
     * (price, waste, description, unit, material, inclusion) is preserved.
     *
     * Identical elements collapse into a single line with a summed quantity —
     * "the same component with exactly the same dimensions and the same
     * parameters should appear once". See mergeKey() for what "identical" means
     * and lockedFromMerge() for the rows that always keep their own line.
     *
     * $options:
     *   override_errors  bool    proceed although the drawing has errors
     *   reason           string  why the user approved it (kept for the audit)
     */
    public function generateItems(array $quote, int $userId, array $options = []): array
    {
        $quoteId    = (int) $quote['id'];
        $drawingRow = $this->drawings->forQuote($quoteId);
        $unitSystem = QuoteCalculator::normalizeUnitSystem($quote['unit_system'] ?? null);
        $drawing    = self::decodeDrawing($drawingRow['data'] ?? null, $unitSystem);
        $list       = $this->listForQuote($quote);
        if (!$list) {
            return ['ok' => false, 'error' => 'no_price_list', 'issues' => [], 'can_override' => false];
        }

        $rules     = QuoteCalculator::rules($list['rules'] ?? null);
        $catalog   = $this->pricing->catalog();
        $itemsById = $this->listItems->mapForList((int) $list['id']);

        $issues     = QuoteCalculator::validate($drawing, $itemsById, $catalog['geometry'], $catalog['unpriced'], $rules);
        $hasErrors  = QuoteCalculator::hasErrors($issues);
        $hardErrors = QuoteCalculator::hasHardErrors($issues);

        // Errors block the quantities by default. The user can deliberately
        // approve them instead (an unclosed wall he knows about), except when
        // there is nothing priceable in the drawing at all.
        $asked = !empty($options['override_errors']);
        // An approval already given for exactly this drawing still stands, so
        // recalculating the very same drawing does not ask again. The moment the
        // drawing changes (a new revision) it has to be approved afresh.
        $standing      = $this->standingErrorOverride($quote, (int) ($drawingRow['revision'] ?? 0));
        $overrideAsked = $asked || $standing;
        if ($hasErrors && (!$overrideAsked || $hardErrors)) {
            return [
                'ok'           => false,
                'error'        => 'invalid_drawing',
                'issues'       => $issues,
                'can_override' => !$hardErrors,
            ];
        }
        $overrideUsed = $hasErrors && $overrideAsked;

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
        $skipped = [];

        // 2–7 — one candidate line per element, not written yet
        $candidates = [];
        foreach ($elements as $el) {
            $type = (string) ($el['type'] ?? '');
            if (in_array($type, $catalog['unpriced'], true)) {
                continue;
            }
            $uid   = (string) ($el['id'] ?? '');
            $row   = $existing[$uid] ?? null;
            $label = $this->elementLabel($el, $catalog['types'], $quote['locale']);

            $edited = $row ? $this->editedFields($row) : [];
            $item   = $itemsById[(string) ($el['materialId'] ?? '')] ?? null;
            // A material chosen "for this quote only" wins over the drawing's material.
            if ($row && in_array('material', $edited, true) && isset($itemsById[(string) $row['price_list_item_id']])) {
                $item = $itemsById[(string) $row['price_list_item_id']];
            }
            if (!$item) {
                // Only reachable with an approved override — report it, never skip in silence.
                $skipped[] = ['element_id' => $uid, 'element_type' => $type, 'label' => $label, 'reason' => 'no_material'];
                continue;
            }

            $materialChanged = $row && (int) $row['price_list_item_id'] !== (int) $item['id'];
            if ($materialChanged) {
                $edited = array_values(array_diff($edited, ['unit_price', 'waste_pct', 'min_price', 'unit', 'description']));
            }

            // 5 — the unit of the quote's system, whichever system the catalogue
            // item is priced in, so a metric quote never prints SF or LF.
            $target = QuoteCalculator::unitForSystem((string) $item['unit'], $unitSystem);
            $unit   = in_array('unit', $edited, true) && $row ? (string) $row['unit'] : $target;
            $m      = QuoteCalculator::measure($el, $elements, $catalog['geometry']);
            $q      = QuoteCalculator::quantity($m, $unit, (string) ($item['calc_basis'] ?? 'auto'), $rules);
            if (!$q['ok'] && $unit !== $target) {
                $unit   = $target;
                $edited = array_values(array_diff($edited, ['unit']));
                $q      = QuoteCalculator::quantity($m, $unit, (string) ($item['calc_basis'] ?? 'auto'), $rules);
            }
            if (!$q['ok']) {
                $skipped[] = [
                    'element_id'   => $uid,
                    'element_type' => $type,
                    'label'        => $label,
                    'reason'       => 'unit_incompatible',
                    'unit'         => strtoupper($unit),
                ];
                continue;
            }

            $fields = [
                'quote_id'           => $quoteId,
                'source'             => 'drawing',
                'element_uid'        => $uid,
                'element_type'       => $type,
                'element_label'      => $label,
                'room_label'         => $roomNames[(string) ($el['room'] ?? '')] ?? null,
                'price_list_item_id' => (int) $item['id'],
                'name'               => $this->itemName($item, $quote['locale']),
                'unit'               => $unit,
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
                // Price per the item's own unit → price per the unit of this quote.
                $factor = $unit === strtoupper((string) $item['unit'])
                    ? 1.0
                    : QuoteCalculator::unitFactor($item['unit']) / QuoteCalculator::unitFactor($unit);
                $fields['material_price']        = round((float) $item['material_price'] * $factor, 2);
                $fields['labor_price']           = round((float) $item['labor_price'] * $factor, 2);
                $fields['equipment_price']       = round((float) $item['equipment_price'] * $factor, 2);
                $fields['margin_pct']            = (float) $item['margin_pct'];
                $fields['unit_price']            = round(QuoteCalculator::salePrice($item) * $factor, 2);
                $fields['price_source']          = QuoteCalculator::priceSource($item, $rules, (string) $list['list_type']);
                $fields['price_list_updated_at'] = $item['price_updated_at'];
            }
            $fields['edited_fields'] = json_encode(array_values(array_unique($edited)));

            $merged = array_merge($row ?? ['discount_pct' => 0, 'include_in_quote' => 1, 'qty_override' => null], $fields);
            $locked = $this->lockedFromMerge($row);

            $candidates[] = [
                'uid'       => $uid,
                'row'       => $row,
                'locked'    => $locked,
                'fields'    => $fields,
                'merged'    => $merged,
                'qty'       => (float) $q['qty'],
                'si_qty'    => (float) $q['si_qty'],
                'breakdown' => QuoteCalculator::breakdown($m, $q, $unit),
                'key'       => $locked ? null : $this->mergeKey($el, $fields, $merged, $m, $q, $unit, (int) $item['id']),
            ];
        }

        // 8 — collapse identical candidates, then write one row per group
        $groups = [];
        $order  = [];
        foreach ($candidates as $i => $candidate) {
            // A locked row is its own group: it is never merged with anything.
            $key = $candidate['key'] ?? ('element:' . $candidate['uid']);
            if (!isset($groups[$key])) {
                $groups[$key] = [];
                $order[]      = $key;
            }
            $groups[$key][] = $i;
        }

        foreach ($order as $key) {
            $members = $groups[$key];
            // Lead with an element that already owns a row, so an existing line
            // is updated (keeping its uuid and its place) instead of recreated.
            $lead = $members[0];
            foreach ($members as $i) {
                if ($candidates[$i]['row'] !== null) {
                    $lead = $i;
                    break;
                }
            }

            $qty  = 0.0;
            $si   = 0.0;
            $uids = [];
            foreach ($members as $i) {
                $qty   += $candidates[$i]['qty'];
                $si    += $candidates[$i]['si_qty'];
                $uids[] = $candidates[$i]['uid'];
            }
            $count = count($members);
            $uid   = $candidates[$lead]['uid'];
            $row   = $candidates[$lead]['row'];

            $fields                        = $candidates[$lead]['fields'];
            $fields['geo_qty']             = round($qty, 4);
            $fields['sort_order']          = $sort++;
            $fields['merged_count']        = $count;
            $fields['merged_element_uids'] = $count > 1 ? json_encode($uids) : null;

            $breakdown                  = $candidates[$lead]['breakdown'];
            $breakdown['si_qty']        = round($si, 4);
            $breakdown['qty']           = round($qty, 4);
            $breakdown['merged_count']  = $count;
            if ($count > 1) {
                $breakdown['merged_element_uids'] = $uids;
                // A bare count, so the line reads the same in every language.
                $fields['element_label'] = mb_substr(trim((string) $fields['element_label']), 0, 170) . ' × ' . $count;
            }
            $fields['calc_breakdown'] = json_encode($breakdown);

            // The drawing changed under a manual quantity: flag it, never overwrite it.
            if ($row && $row['qty_override'] !== null && abs((float) $row['geo_qty'] - $fields['geo_qty']) > 0.0001) {
                $fields['override_conflict'] = 1;
            }

            $line                  = QuoteCalculator::line(array_merge($candidates[$lead]['merged'], $fields), $rules);
            $fields['qty_final']   = $line['qty_final'];
            $fields['line_total']  = $line['line_total'];
            $fields['min_applied'] = $line['min_applied'] ? 1 : 0;

            $seen[$uid] = true;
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

        // Rows of elements that are gone — or that were merged into another line.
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
        $this->recordErrorOverride($quote, $overrideUsed, [
            // A standing approval is not re-signed by whoever recalculates.
            'fresh'    => $asked,
            'reason'   => (string) ($options['reason'] ?? ''),
            'user_id'  => $userId,
            'revision' => (int) ($drawingRow['revision'] ?? 0),
            'errors'   => QuoteCalculator::errorIssues($issues),
            'skipped'  => $skipped,
        ]);
        $this->touchRevision($quote);
        $totals = $this->recalcTotals($this->quotes->find($quoteId));

        $db->transComplete();

        return [
            'ok'       => true,
            'issues'   => $issues,
            'skipped'  => $skipped,
            'override' => $overrideUsed,
            'summary'  => [
                'created'        => $created,
                'updated'        => $updated,
                'removed'        => $removed,
                'merged'         => count($candidates) - count($order),
                'skipped'        => count($skipped),
                'missing_prices' => $totals['missing_count'],
                'version'        => $version,
                'overridden'     => $overrideUsed,
            ],
        ];
    }

    /**
     * Whether the approval recorded on the quote was given for exactly the
     * drawing that is about to be priced. A drawing that has been edited since
     * must be approved again — the approval never carries over to new work.
     */
    private function standingErrorOverride(array $quote, int $revision): bool
    {
        if (empty($quote['errors_overridden_at'])) {
            return false;
        }
        $meta = json_decode((string) ($quote['errors_override_meta'] ?? ''), true);
        return is_array($meta) && (int) ($meta['drawing_revision'] ?? -1) === $revision;
    }

    /**
     * A row the user has taken ownership of never merges into another line, and
     * nothing merges into it: a manual quantity, a hand-edited field, a line
     * excluded from the quote, a note written for the client or a pending
     * override conflict must stay exactly where the user left it.
     */
    private function lockedFromMerge(?array $row): bool
    {
        if ($row === null) {
            return false;
        }
        return $row['qty_override'] !== null
            || $this->editedFields($row) !== []
            || (int) ($row['override_conflict'] ?? 0) === 1
            || (int) ($row['include_in_quote'] ?? 1) !== 1
            || trim((string) ($row['client_note'] ?? '')) !== '';
    }

    /**
     * Two drawing elements make the same bill-of-quantities line only when
     * every part of this key matches: the catalogue item, the unit, the money
     * and the percentages, the text the client reads (name, description, the
     * element and room labels) and — to the fourth decimal of a metre — the
     * measured geometry and the basis it was measured on.
     */
    private function mergeKey(array $el, array $fields, array $merged, array $measure, array $quantity, string $unit, int $itemId): string
    {
        $num = static fn($v) => number_format((float) $v, 4, '.', '');

        return implode('|', [
            'item:' . $itemId,
            'unit:' . strtoupper($unit),
            'price:' . $num($merged['unit_price'] ?? 0),
            'waste:' . $num($merged['waste_pct'] ?? 0),
            'discount:' . $num($merged['discount_pct'] ?? 0),
            'min:' . $num($merged['min_price'] ?? 0),
            'type:' . (string) ($fields['element_type'] ?? ''),
            'label:' . (string) ($fields['element_label'] ?? ''),
            'name:' . (string) ($fields['name'] ?? ''),
            'room:' . (string) ($el['room'] ?? ''),
            'roomLabel:' . (string) ($fields['room_label'] ?? ''),
            'desc:' . md5((string) ($merged['description'] ?? '')),
            'geometry:' . (string) ($measure['geometry'] ?? ''),
            'basis:' . (string) ($quantity['basis'] ?? ''),
            'length:' . $num($measure['length'] ?? 0),
            'height:' . $num($measure['height'] ?? 0),
            'width:' . $num($measure['width'] ?? 0),
            'thickness:' . $num($measure['thickness'] ?? 0),
            'gross:' . $num($measure['gross_area'] ?? 0),
            'openings:' . $num($measure['openings_area'] ?? 0),
            'net:' . $num($measure['net_area'] ?? 0),
            'perimeter:' . $num($measure['perimeter'] ?? 0),
            'count:' . $num($measure['count'] ?? 0),
        ]);
    }

    /**
     * Record — or clear — the manual approval of a drawing that has errors.
     *
     * Written in the spirit of `finalized_with_missing_prices`: the quote itself
     * carries who approved what, when, why, which errors were standing and which
     * elements could not be measured. The flag is dropped again as soon as the
     * quantities are calculated from a drawing that no longer has errors, so it
     * always describes the quote as it is now.
     */
    private function recordErrorOverride(array $quote, bool $used, array $meta): void
    {
        $quoteId = (int) $quote['id'];
        if ($used && empty($meta['fresh']) && !empty($quote['errors_overridden_at'])) {
            return; // the approval on record still describes this drawing
        }
        if (!$used) {
            if (!empty($quote['errors_overridden_at'])) {
                $this->quotes->update($quoteId, [
                    'errors_overridden_at'   => null,
                    'errors_overridden_by'   => null,
                    'errors_override_reason' => null,
                    'errors_override_meta'   => null,
                ]);
            }
            return;
        }

        $userRow = (new UsersModel())->find((int) $meta['user_id']) ?? [];
        $reason  = $this->cleanText($meta['reason'] ?? '', 1000);
        $this->quotes->update($quoteId, [
            'errors_overridden_at'   => date('Y-m-d H:i:s'),
            'errors_overridden_by'   => (int) $meta['user_id'],
            'errors_override_reason' => $reason !== '' ? $reason : null,
            'errors_override_meta'   => json_encode([
                'at'               => date('c'),
                'user_id'          => (int) $meta['user_id'],
                'user_name'        => trim(($userRow['first_name'] ?? '') . ' ' . ($userRow['last_name'] ?? '')),
                'drawing_revision' => (int) $meta['revision'],
                'reason'           => $reason,
                'errors'           => $meta['errors'],
                'skipped'          => $meta['skipped'],
            ]),
        ]);
    }

    /**
     * Add a manual line (standard quotes, labor, equipment…).
     *
     * Manual lines are never merged with anything: the user typed them, so two
     * identical ones are two deliberate lines. A unit taken from the price list
     * follows the quote's unit system, like a line generated from the drawing;
     * a unit the user typed is used exactly as typed.
     */
    public function addManualItem(array $quote, array $data): array
    {
        $list       = $this->listForQuote($quote);
        $rules      = QuoteCalculator::rules($list['rules'] ?? null);
        $unitSystem = QuoteCalculator::normalizeUnitSystem($quote['unit_system'] ?? null);
        $item       = null;
        if (!empty($data['price_list_item_id']) && $list) {
            $candidate = $this->listItems->find((int) $data['price_list_item_id']);
            if ($candidate && (int) $candidate['price_list_id'] === (int) $list['id']) {
                $item = $candidate;
            }
        }

        $typed = isset($data['unit']) && trim((string) $data['unit']) !== '';
        $unit  = strtoupper((string) ($data['unit'] ?? ($item['unit'] ?? 'EA')));
        if (!isset(QuoteCalculator::UNITS[$unit])) {
            $unit  = 'EA';
            $typed = true;
        }
        if (!$typed) {
            $unit = QuoteCalculator::unitForSystem($unit, $unitSystem);
        }
        $priceFactor = ($item && $unit !== strtoupper((string) $item['unit']))
            ? QuoteCalculator::unitFactor($item['unit']) / QuoteCalculator::unitFactor($unit)
            : 1.0;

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
            $row['material_price']        = round((float) $item['material_price'] * $priceFactor, 2);
            $row['labor_price']           = round((float) $item['labor_price'] * $priceFactor, 2);
            $row['equipment_price']       = round((float) $item['equipment_price'] * $priceFactor, 2);
            $row['margin_pct']            = (float) $item['margin_pct'];
            $row['unit_price']            = round(QuoteCalculator::salePrice($item) * $priceFactor, 2);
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

        $rules      = QuoteCalculator::rules($list['rules'] ?? null);
        $unitSystem = QuoteCalculator::normalizeUnitSystem($quote['unit_system'] ?? null);
        $unit       = QuoteCalculator::unitForSystem((string) $item['unit'], $unitSystem);
        $factor     = $unit === strtoupper((string) $item['unit'])
            ? 1.0
            : QuoteCalculator::unitFactor($item['unit']) / QuoteCalculator::unitFactor($unit);
        $edited = array_values(array_diff($this->editedFields($row), ['unit_price', 'waste_pct', 'min_price', 'unit', 'description', 'material']));
        $update = [
            'price_list_item_id'    => (int) $item['id'],
            'name'                  => $this->itemName($item, $quote['locale']),
            'description'           => $item['description'],
            'unit'                  => $unit,
            'waste_pct'             => (float) $item['waste_pct'],
            'min_price'             => (float) $item['min_price'],
            'material_price'        => round((float) $item['material_price'] * $factor, 2),
            'labor_price'           => round((float) $item['labor_price'] * $factor, 2),
            'equipment_price'       => round((float) $item['equipment_price'] * $factor, 2),
            'margin_pct'            => (float) $item['margin_pct'],
            'unit_price'            => round(QuoteCalculator::salePrice($item) * $factor, 2),
            'price_source'          => QuoteCalculator::priceSource($item, $rules, (string) $list['list_type']),
            'price_list_updated_at' => $item['price_updated_at'],
        ];

        if ($row['source'] === 'drawing') {
            $drawingRow = $this->drawings->forQuote((int) $quote['id']);
            $drawing    = self::decodeDrawing($drawingRow['data'] ?? null, $quote['unit_system']);
            $catalog    = $this->pricing->catalog();
            // A merged line stands for several identical elements: the material
            // has to change on all of them, or the line would split in two on the
            // next calculation.
            $uids     = $this->mergedUids($row);
            $measured = [];
            foreach ($drawing['elements'] as $i => $el) {
                if (in_array((string) ($el['id'] ?? ''), $uids, true)) {
                    $measured[] = $el;
                    if ($updateDrawing) {
                        $drawing['elements'][$i]['materialId'] = (int) $item['id'];
                    }
                }
            }
            if ($measured === []) {
                return ['ok' => false, 'error' => 'element_not_found'];
            }

            $qty = 0.0;
            $si  = 0.0;
            $m   = null;
            $q   = null;
            foreach ($measured as $el) {
                $m = QuoteCalculator::measure($el, $drawing['elements'], $catalog['geometry']);
                $q = QuoteCalculator::quantity($m, $unit, (string) ($item['calc_basis'] ?? 'auto'), $rules);
                if (!$q['ok']) {
                    return ['ok' => false, 'error' => 'unit_incompatible'];
                }
                $qty += (float) $q['qty'];
                $si  += (float) $q['si_qty'];
            }

            $breakdown                 = QuoteCalculator::breakdown($m, $q, $unit);
            $breakdown['si_qty']       = round($si, 4);
            $breakdown['qty']          = round($qty, 4);
            $breakdown['merged_count'] = count($measured);
            if (count($measured) > 1) {
                $breakdown['merged_element_uids'] = $uids;
            }
            $update['geo_qty']        = round($qty, 4);
            $update['calc_breakdown'] = json_encode($breakdown);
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
            // A drawing the user already approved by hand stays approved: changing
            // the price list is not a new decision about its errors.
            $gen = $this->generateItems($fresh, $userId, [
                'override_errors' => !empty($fresh['errors_overridden_at']),
                'reason'          => (string) ($fresh['errors_override_reason'] ?? ''),
            ]);
            $result['regenerated'] = $gen['ok'];
            $result['issues']      = $gen['issues'] ?? [];
            $result['skipped']     = $gen['skipped'] ?? [];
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
            'attachments'         => array_map(
                fn(array $attachment): array => $this->presentAttachment($attachment, (string) $quote['uuid']),
                $this->attachments->forQuote((int) $quote['id'])
            ),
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
        $out['unit_system']                   = QuoteCalculator::normalizeUnitSystem($q['unit_system'] ?? null);
        // The manual approval of a drawing that still has errors, so every screen
        // (and anyone auditing the quote later) can see it was a conscious choice.
        $out['errors_overridden']       = !empty($q['errors_overridden_at']);
        $out['errors_override_meta']    = !empty($q['errors_override_meta'])
            ? json_decode((string) $q['errors_override_meta'], true)
            : null;
        $out['errors_overridden_by']    = isset($q['errors_overridden_by']) && $q['errors_overridden_by'] !== null
            ? (int) $q['errors_overridden_by']
            : null;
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
        // How many identical drawing elements this one line stands for.
        $out['merged_count']        = max(1, (int) ($row['merged_count'] ?? 1));
        $out['merged_element_uids'] = $out['merged_count'] > 1 ? $this->mergedUids($row) : [];
        return $out;
    }

    /**
     * An attachment as the app sees it.
     *
     * `url` is the authenticated endpoint, never the file itself: these are the
     * customer's property photos and their architect's plans, so they are read
     * through QuotesController::viewAttachment the same way the generated quote
     * PDF is. The caller adds its token to the URL (see `withAuthToken` on the
     * client), which is what lets an `<img>` tag load it.
     */
    public function presentAttachment(array $a, string $quoteUuid): array
    {
        return [
            'id'         => (int) $a['id'],
            'uuid'       => $a['uuid'],
            'kind'       => $a['kind'],
            'url'        => $this->attachmentFiles->viewUrl($quoteUuid, (string) $a['uuid']),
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

    /**
     * Every drawing element a row stands for: the elements that were merged into
     * it, or just its own element when nothing was merged.
     *
     * @return string[]
     */
    public function mergedUids(array $row): array
    {
        $decoded = json_decode((string) ($row['merged_element_uids'] ?? ''), true);
        $uids    = is_array($decoded) ? array_values(array_filter(array_map('strval', $decoded), static fn($v) => $v !== '')) : [];
        $own     = (string) ($row['element_uid'] ?? '');
        if ($own !== '' && !in_array($own, $uids, true)) {
            array_unshift($uids, $own);
        }
        return $uids;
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

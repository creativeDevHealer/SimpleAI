<?php

namespace App\Libraries;

/**
 * QuoteCalculator
 *
 * Framework-free quantity take-off and pricing rules for price quotes
 * (simpleai.pdf, screens 3.1 → 3.2). The same rules are mirrored in
 * vue/src/utils/quoteCalc.js so the quantities screen updates totals instantly;
 * the server stays the source of truth whenever something is saved.
 *
 * Drawing geometry is stored in metres. A quantity is only converted into the
 * price-list item's unit (SF, LF, EA…) at the very end.
 *
 * Drawing element shapes:
 *   line    (wall)       { id, type, points: [[x,y],[x,y]], height, thickness }
 *   polygon (floor…)     { id, type, points: [[x,y],…], thickness }
 *   opening (door…)      { id, type, wallId, offset, width, height }
 *   point   (electrical) { id, type, points: [[x,y]], count }
 * Every element may carry materialId, label, room and note.
 */
final class QuoteCalculator
{
    /** Price units: dimension and conversion factor from SI (m, m², m³). */
    public const UNITS = [
        'SF'  => ['dim' => 'area',   'factor' => 10.7639104],
        'SY'  => ['dim' => 'area',   'factor' => 1.19599005],
        'M2'  => ['dim' => 'area',   'factor' => 1.0],
        'LF'  => ['dim' => 'length', 'factor' => 3.2808399],
        'M'   => ['dim' => 'length', 'factor' => 1.0],
        'CF'  => ['dim' => 'volume', 'factor' => 35.3146667],
        'CY'  => ['dim' => 'volume', 'factor' => 1.30795062],
        'M3'  => ['dim' => 'volume', 'factor' => 1.0],
        'EA'  => ['dim' => 'count',  'factor' => 1.0],
        'HR'  => ['dim' => 'time',   'factor' => 1.0],
        'DAY' => ['dim' => 'time',   'factor' => 1.0],
    ];

    /** The two measurement systems a quote can be produced in. */
    public const UNIT_SYSTEMS       = ['imperial', 'metric'];
    public const DEFAULT_UNIT_SYSTEM = 'imperial';

    /**
     * Which measurement system a price unit belongs to. `null` means the unit
     * is neutral: a count or a duration means the same thing in both systems.
     */
    public const UNIT_SYSTEM_OF = [
        'SF'  => 'imperial',
        'SY'  => 'imperial',
        'LF'  => 'imperial',
        'CF'  => 'imperial',
        'CY'  => 'imperial',
        'M2'  => 'metric',
        'M'   => 'metric',
        'M3'  => 'metric',
        'EA'  => null,
        'HR'  => null,
        'DAY' => null,
    ];

    /** The unit that measures the same dimension in the other system. */
    public const UNIT_COUNTERPART = [
        'SF' => 'M2',
        'SY' => 'M2',
        'LF' => 'M',
        'CF' => 'M3',
        'CY' => 'M3',
        'M2' => 'SF',
        'M'  => 'LF',
        'M3' => 'CF',
    ];

    /**
     * Errors that no manual approval can clear, because there would be nothing
     * left to price at all. Every other error can be approved by hand (a wall
     * that does not close, a missing size…) — see QuoteService::generateItems().
     */
    public const HARD_ERRORS = ['empty_drawing'];

    /** Section E – calculation rules of a price list. */
    public const DEFAULT_RULES = [
        'deduct_openings'  => true,
        'apply_waste'      => true,
        'qty_decimals'     => 2,
        'round_qty_up'     => false,
        'money_decimals'   => 2,
        'stale_after_days' => 180,
    ];

    /** Geometry of the built-in element codes, used when no catalog row is given. */
    public const DEFAULT_GEOMETRY = [
        'wall'       => 'line',
        'window'     => 'opening',
        'door'       => 'opening',
        'opening'    => 'opening',
        'floor'      => 'polygon',
        'ceiling'    => 'polygon',
        'roof'       => 'polygon',
        'drying'     => 'polygon',
        'room'       => 'polygon',
        'electrical' => 'point',
    ];

    public const BASES = ['auto', 'gross_area', 'net_area', 'length', 'perimeter', 'volume', 'count'];

    private const BASIS_DIMENSION = [
        'gross_area' => 'area',
        'net_area'   => 'area',
        'length'     => 'length',
        'perimeter'  => 'length',
        'volume'     => 'volume',
        'count'      => 'count',
    ];

    /** Two wall ends closer than this (metres) count as connected. */
    public const CONNECT_TOLERANCE = 0.05;

    // =========================================================================
    // Rules and units
    // =========================================================================

    /**
     * Normalise a rules payload (array or JSON string) onto the defaults.
     */
    public static function rules($rules): array
    {
        if (is_string($rules)) {
            $rules = json_decode($rules, true);
        }
        $rules  = is_array($rules) ? $rules : [];
        $merged = array_merge(self::DEFAULT_RULES, array_intersect_key($rules, self::DEFAULT_RULES));

        return [
            'deduct_openings'  => self::truthy($merged['deduct_openings']),
            'apply_waste'      => self::truthy($merged['apply_waste']),
            'qty_decimals'     => max(0, min(4, (int) $merged['qty_decimals'])),
            'round_qty_up'     => self::truthy($merged['round_qty_up']),
            'money_decimals'   => max(0, min(4, (int) $merged['money_decimals'])),
            'stale_after_days' => max(0, (int) $merged['stale_after_days']),
        ];
    }

    public static function unitDimension(?string $unit): ?string
    {
        return self::UNITS[strtoupper((string) $unit)]['dim'] ?? null;
    }

    public static function unitFactor(?string $unit): float
    {
        return (float) (self::UNITS[strtoupper((string) $unit)]['factor'] ?? 1.0);
    }

    /**
     * The quote's unit system, normalised. Anything unknown (null, '', a typo,
     * a value from an older payload) becomes the default instead of silently
     * meaning "imperial" in one place and "metric" in another.
     */
    public static function normalizeUnitSystem($value, string $fallback = self::DEFAULT_UNIT_SYSTEM): string
    {
        $v = is_string($value) ? strtolower(trim($value)) : '';
        if (in_array($v, self::UNIT_SYSTEMS, true)) {
            return $v;
        }
        return in_array($fallback, self::UNIT_SYSTEMS, true) ? $fallback : self::DEFAULT_UNIT_SYSTEM;
    }

    /**
     * The unit a quote in $system must be priced in. A catalogue item sold per
     * SF is quoted per m² in a metric quote, per LF becomes per m, and so on.
     * Neutral units (EA, HR, DAY) and unknown codes are left exactly as they
     * are, and so is a unit that already belongs to the quote's system.
     *
     * The quantity and the unit price are converted with unitRatio(), so the
     * line total is identical — only the unit the client reads changes.
     */
    public static function unitForSystem(?string $unit, $system): string
    {
        $u       = strtoupper(trim((string) $unit));
        $belongs = self::UNIT_SYSTEM_OF[$u] ?? null;
        $target  = is_string($system) ? strtolower(trim($system)) : '';
        if ($belongs === null || !in_array($target, self::UNIT_SYSTEMS, true) || $belongs === $target) {
            return $u;
        }
        return self::UNIT_COUNTERPART[$u] ?? $u;
    }

    /**
     * Quantity conversion factor from one unit to another of the same
     * dimension: qty × ratio, and unit price ÷ ratio. 1.0 when the units are
     * the same, unknown, or measure different things (never a silent rescale).
     */
    public static function unitRatio(?string $from, ?string $to): float
    {
        $f = strtoupper(trim((string) $from));
        $t = strtoupper(trim((string) $to));
        if ($f === $t || !isset(self::UNITS[$f], self::UNITS[$t]) || self::UNITS[$f]['dim'] !== self::UNITS[$t]['dim']) {
            return 1.0;
        }
        $factor = self::unitFactor($f);
        return $factor > 0 ? self::unitFactor($t) / $factor : 1.0;
    }

    public static function geometryOf(array $element, array $typeGeometry = []): ?string
    {
        $type = (string) ($element['type'] ?? '');
        return $typeGeometry[$type] ?? self::DEFAULT_GEOMETRY[$type] ?? null;
    }

    // =========================================================================
    // Geometry
    // =========================================================================

    /** @return array<int, array{0: float, 1: float}> */
    public static function points(array $element): array
    {
        $out = [];
        foreach (($element['points'] ?? []) as $p) {
            if (is_array($p) && isset($p[0], $p[1]) && is_numeric($p[0]) && is_numeric($p[1])) {
                $out[] = [(float) $p[0], (float) $p[1]];
            }
        }
        return $out;
    }

    public static function distance(array $a, array $b): float
    {
        return hypot((float) $b[0] - (float) $a[0], (float) $b[1] - (float) $a[1]);
    }

    public static function polylineLength(array $points): float
    {
        $sum = 0.0;
        for ($i = 1, $n = count($points); $i < $n; $i++) {
            $sum += self::distance($points[$i - 1], $points[$i]);
        }
        return $sum;
    }

    public static function polygonArea(array $points): float
    {
        $n = count($points);
        if ($n < 3) {
            return 0.0;
        }
        $sum = 0.0;
        for ($i = 0; $i < $n; $i++) {
            $p    = $points[$i];
            $q    = $points[($i + 1) % $n];
            $sum += $p[0] * $q[1] - $q[0] * $p[1];
        }
        return abs($sum) / 2.0;
    }

    public static function polygonPerimeter(array $points): float
    {
        $n = count($points);
        if ($n < 3) {
            return 0.0;
        }
        $sum = 0.0;
        for ($i = 0; $i < $n; $i++) {
            $sum += self::distance($points[$i], $points[($i + 1) % $n]);
        }
        return $sum;
    }

    public static function pointSegmentDistance(array $p, array $a, array $b): float
    {
        $dx  = $b[0] - $a[0];
        $dy  = $b[1] - $a[1];
        $len = $dx * $dx + $dy * $dy;
        if ($len <= 0.0) {
            return self::distance($p, $a);
        }
        $t = max(0.0, min(1.0, (($p[0] - $a[0]) * $dx + ($p[1] - $a[1]) * $dy) / $len));
        return self::distance($p, [$a[0] + $t * $dx, $a[1] + $t * $dy]);
    }

    /**
     * Raw measurements of one element, all in metres.
     *
     * @param array $element      the element to measure
     * @param array $elements     every element of the drawing (walls look up their openings)
     * @param array $typeGeometry element code => geometry
     */
    public static function measure(array $element, array $elements, array $typeGeometry = []): array
    {
        $geometry  = self::geometryOf($element, $typeGeometry);
        $points    = self::points($element);
        $thickness = max(0.0, (float) ($element['thickness'] ?? 0));

        $m = [
            'geometry'      => $geometry,
            'length'        => 0.0,
            'height'        => 0.0,
            'width'         => 0.0,
            'gross_area'    => 0.0,
            'openings_area' => 0.0,
            'net_area'      => 0.0,
            'perimeter'     => 0.0,
            'thickness'     => $thickness,
            'count'         => 1.0,
        ];

        switch ($geometry) {
            case 'line':
                $length   = self::polylineLength($points);
                $height   = max(0.0, (float) ($element['height'] ?? 0));
                $gross    = $length * $height;
                $openings = 0.0;
                $id       = (string) ($element['id'] ?? '');
                foreach ($elements as $other) {
                    if (
                        is_array($other)
                        && $id !== ''
                        && (string) ($other['wallId'] ?? '') === $id
                        && self::geometryOf($other, $typeGeometry) === 'opening'
                    ) {
                        $openings += max(0.0, (float) ($other['width'] ?? 0)) * max(0.0, (float) ($other['height'] ?? 0));
                    }
                }
                $m['length']        = $length;
                $m['height']        = $height;
                $m['perimeter']     = $length;
                $m['gross_area']    = $gross;
                $m['openings_area'] = min($openings, $gross);
                $m['net_area']      = max(0.0, $gross - $openings);
                break;

            case 'polygon':
                $area             = self::polygonArea($points);
                $m['gross_area']  = $area;
                $m['net_area']    = $area;
                $m['perimeter']   = self::polygonPerimeter($points);
                $m['length']      = $m['perimeter'];
                break;

            case 'opening':
                $w                = max(0.0, (float) ($element['width'] ?? 0));
                $h                = max(0.0, (float) ($element['height'] ?? 0));
                $m['width']       = $w;
                $m['height']      = $h;
                $m['length']      = $w;
                $m['gross_area']  = $w * $h;
                $m['net_area']    = $w * $h;
                $m['perimeter']   = 2 * ($w + $h);
                break;

            case 'point':
                $m['count'] = max(0.0, (float) ($element['count'] ?? 1));
                break;
        }

        return $m;
    }

    // =========================================================================
    // Quantities
    // =========================================================================

    /**
     * Which measurement feeds a price unit. Returns null when the unit cannot
     * be measured on this geometry (e.g. square feet on an electrical point).
     */
    public static function resolveBasis(?string $geometry, string $unitDim, string $calcBasis, array $rules): ?string
    {
        if ($geometry === null) {
            return null;
        }
        if ($unitDim === 'count' || $unitDim === 'time') {
            return 'count';
        }
        if ($geometry === 'point') {
            return null;
        }

        $calcBasis = in_array($calcBasis, self::BASES, true) ? $calcBasis : 'auto';
        if ($calcBasis !== 'auto' && (self::BASIS_DIMENSION[$calcBasis] ?? null) === $unitDim) {
            return $calcBasis;
        }

        switch ($unitDim) {
            case 'area':
                return ($geometry === 'line' && $rules['deduct_openings']) ? 'net_area' : 'gross_area';
            case 'length':
                return $geometry === 'polygon' ? 'perimeter' : 'length';
            case 'volume':
                return 'volume';
        }
        return null;
    }

    /**
     * Quantity of one element in a price item's unit.
     *
     * @return array{ok: bool, reason: ?string, basis: ?string, si_qty: float, qty: float}
     */
    public static function quantity(array $measure, string $unit, string $calcBasis, array $rules): array
    {
        $unit = strtoupper($unit);
        $dim  = self::unitDimension($unit);
        $fail = static fn(string $reason) => ['ok' => false, 'reason' => $reason, 'basis' => null, 'si_qty' => 0.0, 'qty' => 0.0];

        if ($dim === null) {
            return $fail('unknown_unit');
        }

        $geometry = $measure['geometry'] ?? null;
        $basis    = self::resolveBasis($geometry, $dim, $calcBasis, $rules);
        if ($basis === null) {
            return $fail('unit_incompatible');
        }

        switch ($basis) {
            case 'gross_area':
                $si = $measure['gross_area'];
                break;
            case 'net_area':
                $si = $measure['net_area'];
                break;
            case 'length':
                $si = $measure['length'];
                break;
            case 'perimeter':
                $si = $measure['perimeter'];
                break;
            case 'volume':
                $area = ($geometry === 'line' && !$rules['deduct_openings']) ? $measure['gross_area'] : $measure['net_area'];
                $si   = $area * $measure['thickness'];
                break;
            default:
                $si = $measure['count'];
        }

        $qty = ($dim === 'count' || $dim === 'time') ? $si : $si * self::unitFactor($unit);

        return ['ok' => true, 'reason' => null, 'basis' => $basis, 'si_qty' => (float) $si, 'qty' => round($qty, 4)];
    }

    /**
     * The structured calculation shown when the user taps a quantity
     * ("wall length × height − openings = net area"). Values are in SI; the
     * client formats them in the quote's unit system.
     */
    public static function breakdown(array $measure, array $quantity, string $unit): array
    {
        return [
            'geometry'      => $measure['geometry'] ?? null,
            'basis'         => $quantity['basis'],
            'unit'          => strtoupper($unit),
            'length'        => round($measure['length'], 4),
            'height'        => round($measure['height'], 4),
            'width'         => round($measure['width'], 4),
            'thickness'     => round($measure['thickness'], 4),
            'gross_area'    => round($measure['gross_area'], 4),
            'openings_area' => round($measure['openings_area'], 4),
            'net_area'      => round($measure['net_area'], 4),
            'perimeter'     => round($measure['perimeter'], 4),
            'count'         => round($measure['count'], 4),
            'si_qty'        => round($quantity['si_qty'], 4),
            'qty'           => $quantity['qty'],
        ];
    }

    // =========================================================================
    // Pricing
    // =========================================================================

    /** Unit sale price = (material + labor + equipment) × (1 + margin %). */
    public static function salePrice(array $p): float
    {
        $base = (float) ($p['material_price'] ?? 0) + (float) ($p['labor_price'] ?? 0) + (float) ($p['equipment_price'] ?? 0);
        return $base * (1 + (float) ($p['margin_pct'] ?? 0) / 100);
    }

    public static function roundTo(float $value, int $decimals, bool $up = false): float
    {
        $f = 10 ** $decimals;
        if ($up) {
            return ceil(round($value * $f, 6)) / $f;
        }
        return round($value, $decimals);
    }

    /**
     * Where a price comes from: price_list | client | missing | stale.
     * (manual is decided by the caller, because it depends on what the user edited.)
     */
    public static function priceSource(?array $item, array $rules, string $listType = 'standard', ?int $now = null): string
    {
        if (!$item || self::salePrice($item) <= 0) {
            return 'missing';
        }
        $days    = (int) $rules['stale_after_days'];
        $updated = $item['price_updated_at'] ?? $item['updated_at'] ?? null;
        if ($days > 0 && $updated) {
            $ts = strtotime((string) $updated);
            if ($ts !== false && (($now ?? time()) - $ts) > $days * 86400) {
                return 'stale';
            }
        }
        return $listType === 'client' ? 'client' : 'price_list';
    }

    /**
     * One bill-of-quantities line.
     *
     * The measured quantity (or the manual override that replaces it) gets the
     * waste % added, is rounded, multiplied by the unit price and discounted.
     * A line never totals less than its minimum price.
     */
    public static function line(array $row, array $rules): array
    {
        $override = $row['qty_override'] ?? null;
        $base     = ($override !== null && $override !== '') ? (float) $override : (float) ($row['geo_qty'] ?? 0);
        $waste    = $rules['apply_waste'] ? (float) ($row['waste_pct'] ?? 0) : 0.0;
        $qty      = self::roundTo(max(0.0, $base) * (1 + $waste / 100), $rules['qty_decimals'], $rules['round_qty_up']);

        $unitPrice = round((float) ($row['unit_price'] ?? 0), $rules['money_decimals']);
        $discount  = max(0.0, min(100.0, (float) ($row['discount_pct'] ?? 0)));
        $net       = $qty * $unitPrice * (1 - $discount / 100);

        $min        = (float) ($row['min_price'] ?? 0);
        $minApplied = $min > 0 && $qty > 0 && $net < $min;

        return [
            'qty_final'   => $qty,
            'line_total'  => round($minApplied ? $min : $net, $rules['money_decimals']),
            'min_applied' => $minApplied,
        ];
    }

    /**
     * Quote totals over the rows that are included in the quote.
     */
    public static function totals(array $rows, float $taxRate, array $rules): array
    {
        $subtotal = 0.0;
        $missing  = 0;
        $included = 0;
        foreach ($rows as $row) {
            if (!self::truthy($row['include_in_quote'] ?? 1)) {
                continue;
            }
            $included++;
            if (($row['price_source'] ?? '') === 'missing') {
                $missing++;
            }
            $subtotal += (float) ($row['line_total'] ?? 0);
        }
        $d        = $rules['money_decimals'];
        $subtotal = round($subtotal, $d);
        $tax      = round($subtotal * $taxRate / 100, $d);

        return [
            'subtotal'       => $subtotal,
            'tax_amount'     => $tax,
            'total'          => round($subtotal + $tax, $d),
            'missing_count'  => $missing,
            'included_count' => $included,
        ];
    }

    // =========================================================================
    // Validation (rules for leaving the drawing screen)
    // =========================================================================

    /**
     * Check a drawing before quantities are calculated (simpleai.pdf, "important note").
     *
     * Errors block the move to the quantities screen; warnings (unconnected
     * walls, missing prices) are shown but the user may continue.
     *
     * @param array $drawing      { elements: [...] }
     * @param array $itemsById    price list items keyed by id (string or int keys)
     * @param array $typeGeometry element code => geometry
     * @param array $unpricedTypes element codes that are never priced (e.g. room)
     * @return array<int, array{level: string, code: string, element_id: ?string, params: array}>
     */
    public static function validate(array $drawing, array $itemsById, array $typeGeometry, array $unpricedTypes, array $rules): array
    {
        $elements = array_values(array_filter($drawing['elements'] ?? [], 'is_array'));
        $byId     = [];
        foreach ($elements as $el) {
            $byId[(string) ($el['id'] ?? '')] = $el;
        }

        $issues        = [];
        $pricedCount   = 0;
        $missingPrices = [];

        foreach ($elements as $el) {
            $id   = (string) ($el['id'] ?? '');
            $type = (string) ($el['type'] ?? '');
            if (in_array($type, $unpricedTypes, true)) {
                continue;
            }

            $geometry = self::geometryOf($el, $typeGeometry);
            if ($geometry === null) {
                $issues[] = self::issue('error', 'unknown_type', $id, ['type' => $type]);
                continue;
            }
            $pricedCount++;
            $m = self::measure($el, $elements, $typeGeometry);

            // Geometry must make sense.
            $geometryOk = true;
            if ($geometry === 'polygon' && count(self::points($el)) < 3) {
                $issues[]   = self::issue('error', 'invalid_geometry', $id, ['reason' => 'polygon_points']);
                $geometryOk = false;
            } elseif ($geometry === 'line' && count(self::points($el)) < 2) {
                $issues[]   = self::issue('error', 'invalid_geometry', $id, ['reason' => 'line_points']);
                $geometryOk = false;
            } elseif ($geometry === 'point' && count(self::points($el)) < 1) {
                $issues[]   = self::issue('error', 'invalid_geometry', $id, ['reason' => 'point_position']);
                $geometryOk = false;
            } elseif ($geometry === 'opening') {
                $wall = $byId[(string) ($el['wallId'] ?? '')] ?? null;
                if (!$wall || self::geometryOf($wall, $typeGeometry) !== 'line') {
                    $issues[]   = self::issue('error', 'invalid_geometry', $id, ['reason' => 'opening_without_wall']);
                    $geometryOk = false;
                } else {
                    $wallLength = self::polylineLength(self::points($wall));
                    $end        = max(0.0, (float) ($el['offset'] ?? 0)) + (float) ($el['width'] ?? 0);
                    if ($end > $wallLength + self::CONNECT_TOLERANCE) {
                        $issues[]   = self::issue('error', 'invalid_geometry', $id, ['reason' => 'opening_outside_wall']);
                        $geometryOk = false;
                    }
                    $wallHeight = (float) ($wall['height'] ?? 0);
                    if ($wallHeight > 0 && (float) ($el['height'] ?? 0) > $wallHeight + self::CONNECT_TOLERANCE) {
                        $issues[]   = self::issue('error', 'invalid_geometry', $id, ['reason' => 'opening_taller_than_wall']);
                        $geometryOk = false;
                    }
                }
            }

            // Every relevant element needs a size.
            $hasDims = false;
            switch ($geometry) {
                case 'line':
                    $hasDims = $m['length'] > 0 && $m['height'] > 0;
                    break;
                case 'polygon':
                    $hasDims = $m['gross_area'] > 0;
                    break;
                case 'opening':
                    $hasDims = $m['width'] > 0 && $m['height'] > 0;
                    break;
                case 'point':
                    $hasDims = $m['count'] > 0;
                    break;
            }
            if ($geometryOk && !$hasDims) {
                $issues[] = self::issue('error', 'no_dimensions', $id, []);
            }

            // Every element needs a material that exists in the active price list.
            $materialId = $el['materialId'] ?? null;
            if ($materialId === null || $materialId === '') {
                $issues[] = self::issue('error', 'no_material', $id, []);
                continue;
            }
            $item = $itemsById[(string) $materialId] ?? $itemsById[(int) $materialId] ?? null;
            if (!$item) {
                $issues[] = self::issue('error', 'material_not_found', $id, []);
                continue;
            }

            // The material's unit must be measurable on this element.
            $q = self::quantity($m, (string) ($item['unit'] ?? ''), (string) ($item['calc_basis'] ?? 'auto'), $rules);
            if (!$q['ok']) {
                $issues[] = self::issue('error', 'unit_incompatible', $id, ['unit' => strtoupper((string) ($item['unit'] ?? ''))]);
                continue;
            }
            if ($q['basis'] === 'volume' && $m['thickness'] <= 0) {
                $issues[] = self::issue('error', 'no_thickness', $id, []);
            }

            // Missing prices are a warning — they can be filled in on the next screen.
            if (self::salePrice($item) <= 0) {
                $missingPrices[(string) $materialId] = (string) ($item['name_en'] ?? '');
            }
        }

        // Walls that are not connected to any other wall (only meaningful with 2+ walls).
        $walls = array_values(array_filter(
            $elements,
            static fn($e) => self::geometryOf($e, $typeGeometry) === 'line' && !in_array((string) ($e['type'] ?? ''), $unpricedTypes, true)
        ));
        if (count($walls) > 1) {
            foreach ($walls as $i => $wall) {
                $pts = self::points($wall);
                if (count($pts) < 2) {
                    continue;
                }
                foreach ([$pts[0], $pts[count($pts) - 1]] as $end) {
                    if (!self::isConnected($end, $walls, $i)) {
                        $issues[] = self::issue('warning', 'unconnected_wall', (string) ($wall['id'] ?? ''), []);
                        break;
                    }
                }
            }
        }

        if ($pricedCount === 0) {
            $issues[] = self::issue('error', 'empty_drawing', null, []);
        }

        foreach ($missingPrices as $materialId => $name) {
            $issues[] = self::issue('warning', 'missing_price', null, ['material_id' => $materialId, 'name' => $name]);
        }

        return $issues;
    }

    public static function hasErrors(array $issues): bool
    {
        foreach ($issues as $issue) {
            if (($issue['level'] ?? '') === 'error') {
                return true;
            }
        }
        return false;
    }

    /**
     * True when the drawing cannot be priced even if the user approves its
     * errors by hand (today: nothing priceable has been drawn at all).
     */
    public static function hasHardErrors(array $issues): bool
    {
        foreach ($issues as $issue) {
            if (($issue['level'] ?? '') === 'error' && in_array($issue['code'] ?? '', self::HARD_ERRORS, true)) {
                return true;
            }
        }
        return false;
    }

    /** The errors a manual approval would have to cover, for the audit record. */
    public static function errorIssues(array $issues): array
    {
        return array_values(array_filter($issues, static fn($i) => ($i['level'] ?? '') === 'error'));
    }

    // =========================================================================
    // Helpers
    // =========================================================================

    private static function isConnected(array $end, array $walls, int $selfIndex): bool
    {
        foreach ($walls as $j => $other) {
            if ($j === $selfIndex) {
                continue;
            }
            $pts = self::points($other);
            for ($k = 1, $n = count($pts); $k < $n; $k++) {
                if (self::pointSegmentDistance($end, $pts[$k - 1], $pts[$k]) <= self::CONNECT_TOLERANCE) {
                    return true;
                }
            }
        }
        return false;
    }

    private static function issue(string $level, string $code, ?string $elementId, array $params): array
    {
        return ['level' => $level, 'code' => $code, 'element_id' => $elementId, 'params' => $params];
    }

    public static function truthy($value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_string($value)) {
            return !in_array(strtolower(trim($value)), ['', '0', 'false', 'no', 'off'], true);
        }
        return (bool) $value;
    }
}

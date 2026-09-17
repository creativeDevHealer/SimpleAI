<?php

use App\Libraries\QuoteCalculator;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class QuoteCalculatorTest extends TestCase
{
    private function rules(array $overrides = []): array
    {
        return QuoteCalculator::rules($overrides);
    }

    /** 5.00 m × 2.80 m wall with a 1.5 m² door — the worked example in simpleai.pdf. */
    private function wallWithDoor(): array
    {
        return [
            ['id' => 'w1', 'type' => 'wall', 'points' => [[0, 0], [5, 0]], 'height' => 2.8, 'thickness' => 0.1, 'materialId' => 1],
            ['id' => 'd1', 'type' => 'door', 'wallId' => 'w1', 'offset' => 1, 'width' => 1.0, 'height' => 1.5, 'materialId' => 2],
        ];
    }

    public function testWallMeasurementMatchesTheSpecExample(): void
    {
        $elements = $this->wallWithDoor();
        $m        = QuoteCalculator::measure($elements[0], $elements);

        $this->assertEqualsWithDelta(5.0, $m['length'], 1e-9);
        $this->assertEqualsWithDelta(14.0, $m['gross_area'], 1e-9);
        $this->assertEqualsWithDelta(1.5, $m['openings_area'], 1e-9);
        $this->assertEqualsWithDelta(12.5, $m['net_area'], 1e-9);
    }

    public function testAreaUnitDeductsOpeningsUnlessTheRuleIsOff(): void
    {
        $elements = $this->wallWithDoor();
        $m        = QuoteCalculator::measure($elements[0], $elements);

        $net = QuoteCalculator::quantity($m, 'M2', 'auto', $this->rules());
        $this->assertSame('net_area', $net['basis']);
        $this->assertEqualsWithDelta(12.5, $net['qty'], 1e-4);

        $gross = QuoteCalculator::quantity($m, 'M2', 'auto', $this->rules(['deduct_openings' => false]));
        $this->assertSame('gross_area', $gross['basis']);
        $this->assertEqualsWithDelta(14.0, $gross['qty'], 1e-4);

        // A material can force gross area even when the list deducts openings.
        $forced = QuoteCalculator::quantity($m, 'M2', 'gross_area', $this->rules());
        $this->assertEqualsWithDelta(14.0, $forced['qty'], 1e-4);
    }

    public function testConvertsToImperialUnits(): void
    {
        $elements = $this->wallWithDoor();
        $m        = QuoteCalculator::measure($elements[0], $elements);

        $sf = QuoteCalculator::quantity($m, 'SF', 'auto', $this->rules());
        $this->assertEqualsWithDelta(134.5489, $sf['qty'], 1e-3);

        $lf = QuoteCalculator::quantity($m, 'LF', 'auto', $this->rules());
        $this->assertSame('length', $lf['basis']);
        $this->assertEqualsWithDelta(16.4042, $lf['qty'], 1e-3);
    }

    public function testVolumeUsesThickness(): void
    {
        $elements = $this->wallWithDoor();
        $m        = QuoteCalculator::measure($elements[0], $elements);
        $q        = QuoteCalculator::quantity($m, 'M3', 'auto', $this->rules());
        $this->assertEqualsWithDelta(1.25, $q['qty'], 1e-4);
    }

    public function testPolygonAreaAndPerimeter(): void
    {
        $floor = ['id' => 'f', 'type' => 'floor', 'points' => [[0, 0], [4, 0], [4, 3], [0, 3]]];
        $m     = QuoteCalculator::measure($floor, [$floor]);
        $this->assertEqualsWithDelta(12.0, $m['gross_area'], 1e-9);
        $this->assertEqualsWithDelta(14.0, $m['perimeter'], 1e-9);

        $lf = QuoteCalculator::quantity($m, 'M', 'auto', $this->rules());
        $this->assertSame('perimeter', $lf['basis']);
        $this->assertEqualsWithDelta(14.0, $lf['qty'], 1e-4);
    }

    public function testAreaUnitOnAPointIsIncompatible(): void
    {
        $point = ['id' => 'e', 'type' => 'electrical', 'points' => [[1, 1]], 'count' => 3];
        $m     = QuoteCalculator::measure($point, [$point]);

        $this->assertFalse(QuoteCalculator::quantity($m, 'SF', 'auto', $this->rules())['ok']);
        $each = QuoteCalculator::quantity($m, 'EA', 'auto', $this->rules());
        $this->assertTrue($each['ok']);
        $this->assertEqualsWithDelta(3.0, $each['qty'], 1e-9);
    }

    public function testSalePriceAppliesMargin(): void
    {
        $price = QuoteCalculator::salePrice(['material_price' => 100, 'labor_price' => 20, 'equipment_price' => 0, 'margin_pct' => 25]);
        $this->assertEqualsWithDelta(150.0, $price, 1e-9);
    }

    public function testLineAppliesWasteDiscountAndMinimum(): void
    {
        $rules = $this->rules();

        $line = QuoteCalculator::line(['geo_qty' => 12.5, 'waste_pct' => 10, 'unit_price' => 2, 'discount_pct' => 0], $rules);
        $this->assertEqualsWithDelta(13.75, $line['qty_final'], 1e-9);
        $this->assertEqualsWithDelta(27.5, $line['line_total'], 1e-9);

        $discounted = QuoteCalculator::line(['geo_qty' => 10, 'unit_price' => 10, 'discount_pct' => 20], $rules);
        $this->assertEqualsWithDelta(80.0, $discounted['line_total'], 1e-9);

        $minimum = QuoteCalculator::line(['geo_qty' => 1, 'unit_price' => 10, 'min_price' => 150], $rules);
        $this->assertTrue($minimum['min_applied']);
        $this->assertEqualsWithDelta(150.0, $minimum['line_total'], 1e-9);

        $override = QuoteCalculator::line(['geo_qty' => 12.5, 'qty_override' => 20, 'unit_price' => 1], $rules);
        $this->assertEqualsWithDelta(20.0, $override['qty_final'], 1e-9);

        $roundedUp = QuoteCalculator::line(['geo_qty' => 10.001, 'unit_price' => 1], $this->rules(['round_qty_up' => true, 'qty_decimals' => 0]));
        $this->assertEqualsWithDelta(11.0, $roundedUp['qty_final'], 1e-9);
    }

    public function testTotalsSkipExcludedRowsAndCountMissingPrices(): void
    {
        $rows = [
            ['line_total' => 100, 'include_in_quote' => 1, 'price_source' => 'price_list'],
            ['line_total' => 50, 'include_in_quote' => 0, 'price_source' => 'price_list'],
            ['line_total' => 0, 'include_in_quote' => 1, 'price_source' => 'missing'],
        ];
        $totals = QuoteCalculator::totals($rows, 17, $this->rules());

        $this->assertEqualsWithDelta(100.0, $totals['subtotal'], 1e-9);
        $this->assertEqualsWithDelta(17.0, $totals['tax_amount'], 1e-9);
        $this->assertEqualsWithDelta(117.0, $totals['total'], 1e-9);
        $this->assertSame(1, $totals['missing_count']);
        $this->assertSame(2, $totals['included_count']);
    }

    public function testPriceSource(): void
    {
        $rules = $this->rules(['stale_after_days' => 30]);
        $now   = strtotime('2026-09-10 12:00:00');

        $this->assertSame('missing', QuoteCalculator::priceSource(null, $rules, 'standard', $now));
        $this->assertSame('missing', QuoteCalculator::priceSource(['material_price' => 0], $rules, 'standard', $now));
        $this->assertSame('stale', QuoteCalculator::priceSource(['material_price' => 5, 'price_updated_at' => '2026-01-01 00:00:00'], $rules, 'standard', $now));
        $this->assertSame('price_list', QuoteCalculator::priceSource(['material_price' => 5, 'price_updated_at' => '2026-09-01 00:00:00'], $rules, 'standard', $now));
        $this->assertSame('client', QuoteCalculator::priceSource(['material_price' => 5, 'price_updated_at' => '2026-09-01 00:00:00'], $rules, 'client', $now));
    }

    public function testValidationBlocksMissingMaterialAndWarnsOnMissingPrice(): void
    {
        $items = [
            '1' => ['id' => 1, 'unit' => 'SF', 'material_price' => 1, 'name_en' => 'Drywall'],
            '2' => ['id' => 2, 'unit' => 'EA', 'material_price' => 0, 'name_en' => 'Door'],
        ];
        $drawing = ['elements' => array_merge($this->wallWithDoor(), [
            ['id' => 'f1', 'type' => 'floor', 'points' => [[0, 0], [5, 0], [5, 4], [0, 4]]], // no material
        ])];

        $issues = QuoteCalculator::validate($drawing, $items, [], ['room'], $this->rules());
        $codes  = array_column($issues, 'code');

        $this->assertContains('no_material', $codes);
        $this->assertContains('missing_price', $codes);
        $this->assertTrue(QuoteCalculator::hasErrors($issues));
    }

    public function testValidationRejectsOpeningsOutsideTheirWall(): void
    {
        $items   = ['1' => ['id' => 1, 'unit' => 'SF', 'material_price' => 1], '2' => ['id' => 2, 'unit' => 'EA', 'material_price' => 1]];
        $drawing = ['elements' => [
            ['id' => 'w1', 'type' => 'wall', 'points' => [[0, 0], [2, 0]], 'height' => 2.5, 'materialId' => 1],
            ['id' => 'd1', 'type' => 'door', 'wallId' => 'w1', 'offset' => 1.5, 'width' => 0.9, 'height' => 2.0, 'materialId' => 2],
        ]];

        $issues = QuoteCalculator::validate($drawing, $items, [], ['room'], $this->rules());
        $this->assertSame('opening_outside_wall', $issues[0]['params']['reason'] ?? null);
    }

    public function testValidationWarnsAboutUnconnectedWalls(): void
    {
        $items   = ['1' => ['id' => 1, 'unit' => 'SF', 'material_price' => 1]];
        $drawing = ['elements' => [
            ['id' => 'a', 'type' => 'wall', 'points' => [[0, 0], [4, 0]], 'height' => 2.5, 'materialId' => 1],
            ['id' => 'b', 'type' => 'wall', 'points' => [[4, 0], [4, 3]], 'height' => 2.5, 'materialId' => 1],
            ['id' => 'c', 'type' => 'wall', 'points' => [[10, 10], [12, 10]], 'height' => 2.5, 'materialId' => 1],
        ]];

        $issues   = QuoteCalculator::validate($drawing, $items, [], ['room'], $this->rules());
        $warnings = array_values(array_filter($issues, static fn($i) => $i['code'] === 'unconnected_wall'));

        $this->assertFalse(QuoteCalculator::hasErrors($issues));
        $this->assertSame(['a', 'b', 'c'], array_column($warnings, 'element_id'));
    }
}

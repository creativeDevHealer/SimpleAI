<?php
/**
 * Price quote / bill of quantities / invoice PDF.
 *
 * @var array $doc Built by App\Services\QuoteDocumentService
 */
use App\Services\QuoteDocumentService as Doc;

$l       = $doc['labels'];
$sym     = $doc['currency_symbol'];
$money   = static fn($v) => Doc::money((float) $v, $sym);
$qty     = static fn($v) => Doc::quantity((float) $v);
$date    = static fn($v) => $v ? date('m/d/Y', strtotime((string) $v)) : '';
if ($doc['locale'] === 'he') {
    $date = static fn($v) => $v ? date('d/m/Y', strtotime((string) $v)) : '';
}
$c       = $doc['contractor'];
$client  = $doc['client'];
$showP   = $doc['show_prices'];

// Group rows by room while keeping their order of appearance.
$groups = [];
foreach ($doc['items'] as $item) {
    $key = (string) ($item['room'] ?? '');
    $groups[$key][] = $item;
}
$showGroups = count($groups) > 1 || (count($groups) === 1 && array_key_first($groups) !== '');
$hasDiscount = false;
foreach ($doc['items'] as $item) {
    if ($item['discount_pct'] > 0) {
        $hasDiscount = true;
        break;
    }
}
$colCount = 3 + ($showP ? 2 : 0) + ($showP && $hasDiscount ? 1 : 0);
?>
<!DOCTYPE html>
<html lang="<?= esc($doc['locale']) ?>" dir="<?= esc($doc['dir']) ?>">

<head>
    <meta charset="UTF-8">
    <title><?= esc($doc['title'] . ' ' . $doc['number']) ?></title>

    <!-- Google Fonts - Assistant (carries Hebrew; headless Chrome has no Hebrew
         font of its own, so without this Hebrew documents fall back to tofu). -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Assistant:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
        * { box-sizing: border-box; }
        body {
            font-family: 'Assistant', 'Segoe UI', Arial, sans-serif;
            color: #1f2937;
            font-size: 11px;
            line-height: 1.45;
            margin: 0;
            direction: <?= $doc['dir'] ?>;
        }
        .top {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 16px;
            padding-bottom: 14px;
            border-bottom: 3px solid #2ab252;
        }
        .brand { display: flex; gap: 12px; align-items: center; }
        .brand img { max-height: 58px; max-width: 170px; object-fit: contain; }
        .brand-name { font-size: 16px; font-weight: 800; color: #111827; }
        .brand-meta { color: #6b7280; font-size: 10px; }
        .doc-head { text-align: end; }
        .doc-head h1 { margin: 0; font-size: 24px; color: #14532d; letter-spacing: -0.3px; }
        .doc-number { font-size: 14px; font-weight: 700; color: #374151; }
        .doc-dates { color: #6b7280; font-size: 10.5px; margin-top: 4px; }
        .chip {
            display: inline-block;
            margin-top: 6px;
            padding: 2px 9px;
            border-radius: 10px;
            background: #dcfce7;
            color: #166534;
            font-size: 9.5px;
            font-weight: 700;
        }
        .parties { display: flex; gap: 12px; margin: 16px 0 12px; }
        .party {
            flex: 1;
            background: #f8faf8;
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            padding: 10px 12px;
        }
        .party h3 {
            margin: 0 0 6px;
            font-size: 9.5px;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: #16a34a;
        }
        .party .name { font-size: 12.5px; font-weight: 700; color: #111827; }
        .party .line { color: #4b5563; }
        .project { margin: 0 0 10px; color: #374151; }
        .project strong { color: #111827; }
        /* Intake details — scope of work, property description, property photo.
           Only ever printed for the parts that were actually filled in. */
        .details {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            margin: 0 0 12px;
            padding: 10px 12px;
            background: #f8faf8;
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            page-break-inside: avoid;
        }
        .details-text { flex: 1; min-width: 0; }
        .detail + .detail { margin-top: 8px; }
        .detail h4 {
            margin: 0 0 2px;
            font-size: 9.5px;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: #16a34a;
        }
        .detail p { margin: 0; white-space: pre-line; color: #374151; }
        .details-photo {
            flex: none;
            width: 150px;
            margin: 0;
            padding: 5px;
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 6px;
            text-align: center;
        }
        .details-photo img {
            max-width: 100%;
            max-height: 105px;
            object-fit: contain;
            border-radius: 4px;
        }
        .details-photo figcaption { margin-top: 4px; color: #6b7280; font-size: 9px; }
        table.items { width: 100%; border-collapse: collapse; }
        table.items thead th {
            background: #f3f4f6;
            color: #374151;
            font-size: 9.5px;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            padding: 7px 8px;
            text-align: start;
            border-bottom: 1px solid #d1d5db;
        }
        table.items td { padding: 7px 8px; border-bottom: 1px solid #eef0f2; vertical-align: top; }
        table.items tr { page-break-inside: avoid; }
        .num { text-align: end; white-space: nowrap; }
        .item-name { font-weight: 700; color: #111827; }
        .item-desc { color: #6b7280; font-size: 10px; margin-top: 2px; white-space: pre-line; }
        .item-note { color: #92400e; font-size: 10px; margin-top: 2px; }
        .min-flag { color: #9ca3af; font-size: 9px; }
        .group-row td {
            background: #f0fdf4;
            color: #166534;
            font-weight: 700;
            font-size: 10.5px;
            padding: 5px 8px;
        }
        .totals { width: 290px; margin-top: 12px; margin-inline-start: auto; border-collapse: collapse; }
        .totals td { padding: 4px 8px; }
        .totals .grand td {
            font-size: 14px;
            font-weight: 800;
            border-top: 2px solid #111827;
            padding-top: 7px;
        }
        .block { margin-top: 18px; page-break-inside: avoid; }
        .block h4 {
            margin: 0 0 4px;
            font-size: 10px;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #16a34a;
        }
        .block p { margin: 0; white-space: pre-line; color: #374151; }
        .signatures { display: flex; gap: 28px; margin-top: 26px; page-break-inside: avoid; }
        .sig { flex: 1; }
        .sig-box { height: 66px; display: flex; align-items: flex-end; }
        .sig-box img { max-height: 62px; max-width: 220px; }
        .sig-line { border-top: 1px solid #9ca3af; padding-top: 5px; color: #6b7280; font-size: 10px; }
        .stamp {
            position: fixed;
            top: 38%;
            left: 0;
            right: 0;
            text-align: center;
            font-size: 96px;
            font-weight: 900;
            color: rgba(220, 38, 38, 0.13);
            transform: rotate(-18deg);
            letter-spacing: 6px;
        }
        .stamp.paid { color: rgba(22, 163, 74, 0.14); }
        .empty { text-align: center; color: #9ca3af; padding: 24px; }
        /* Appendix — the drawing, on a page of its own at the end. */
        .appendix { page-break-before: always; break-before: page; padding-top: 4px; }
        .appendix h2 {
            margin: 0;
            font-size: 15px;
            color: #14532d;
            border-bottom: 2px solid #2ab252;
            padding-bottom: 6px;
        }
        .appendix p { margin: 6px 0 10px; color: #6b7280; font-size: 10px; }
        .appendix-figure {
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            padding: 8px;
            text-align: center;
            background: #ffffff;
        }
        .appendix-figure img { max-width: 100%; max-height: 215mm; object-fit: contain; }
    </style>
</head>

<body>
    <?php if (!empty($doc['stamp'])): ?>
        <div class="stamp <?= $doc['status'] === 'paid' ? 'paid' : '' ?>"><?= esc($doc['stamp']) ?></div>
    <?php endif; ?>

    <div class="top">
        <div class="brand">
            <?php if (!empty($c['logo'])): ?>
                <img src="<?= $c['logo'] ?>" alt="">
            <?php endif; ?>
            <div>
                <div class="brand-name"><?= esc($c['name'] ?? '') ?></div>
                <div class="brand-meta">
                    <?= esc(implode(' · ', array_filter([$c['address'] ?? null, $c['phone'] ?? null, $c['mobile'] ?? null, $c['email'] ?? null, $c['website'] ?? null]))) ?>
                </div>
            </div>
        </div>
        <div class="doc-head">
            <h1><?= esc($doc['title']) ?></h1>
            <div class="doc-number"><?= esc($doc['number']) ?></div>
            <div class="doc-dates">
                <?= esc($doc['date_label']) ?>: <?= esc($date($doc['date'])) ?>
                <?php if (!empty($doc['second_date'])): ?>
                    &nbsp;·&nbsp; <?= esc($doc['second_date_label']) ?>: <?= esc($date($doc['second_date'])) ?>
                <?php endif; ?>
            </div>
            <?php if (!empty($doc['revision']) && $doc['revision'] > 1): ?>
                <span class="chip"><?= esc($l['revision']) ?> <?= (int) $doc['revision'] ?></span>
            <?php endif; ?>
        </div>
    </div>

    <div class="parties">
        <div class="party">
            <h3><?= esc($l['from']) ?></h3>
            <div class="name"><?= esc($c['name'] ?? '') ?></div>
            <?php if (!empty($c['person']) && $c['person'] !== ($c['name'] ?? '')): ?><div class="line"><?= esc($c['person']) ?></div><?php endif; ?>
            <?php if (!empty($c['address'])): ?><div class="line"><?= esc($c['address']) ?></div><?php endif; ?>
            <?php if (!empty($c['phone'])): ?><div class="line"><?= esc($l['phone']) ?>: <?= esc($c['phone']) ?></div><?php endif; ?>
            <?php if (!empty($c['mobile'])): ?><div class="line"><?= esc($l['mobile']) ?>: <?= esc($c['mobile']) ?></div><?php endif; ?>
            <?php if (!empty($c['email'])): ?><div class="line"><?= esc($l['email']) ?>: <?= esc($c['email']) ?></div><?php endif; ?>
        </div>
        <div class="party">
            <h3><?= esc($doc['kind'] === 'invoice' ? $l['bill_to'] : $l['prepared_for']) ?></h3>
            <div class="name"><?= esc($client['name'] ?: '—') ?></div>
            <?php if (!empty($client['address'])): ?>
                <div class="line"><?= esc($client['address']) ?><?= !empty($client['zip']) ? ' ' . esc($client['zip']) : '' ?></div>
            <?php endif; ?>
            <?php if (!empty($client['phone'])): ?><div class="line"><?= esc($l['phone']) ?>: <?= esc($client['phone']) ?></div><?php endif; ?>
            <?php if (!empty($client['email'])): ?><div class="line"><?= esc($l['email']) ?>: <?= esc($client['email']) ?></div><?php endif; ?>
            <?php if (!empty($client['claim_number'])): ?><div class="line"><?= esc($l['claim_number']) ?> <?= esc($client['claim_number']) ?></div><?php endif; ?>
            <?php if (!empty($client['received_date'])): ?><div class="line"><?= esc($l['received_date']) ?>: <?= esc($date($client['received_date'])) ?></div><?php endif; ?>
        </div>
    </div>

    <?php if (!empty($doc['project']) || !empty($doc['property_address'])): ?>
        <p class="project">
            <?php if (!empty($doc['project'])): ?><strong><?= esc($l['project']) ?>:</strong> <?= esc($doc['project']) ?><?php endif; ?>
            <?php if (!empty($doc['property_address']) && $doc['property_address'] !== $client['address']): ?>
                &nbsp;·&nbsp; <strong><?= esc($l['property_address']) ?>:</strong> <?= esc($doc['property_address']) ?>
            <?php endif; ?>
        </p>
    <?php endif; ?>

    <?php
    /*
     * What the quote was filled in with: the scope of work, the description of
     * the property and the photo of it. Every part is printed only when it has
     * a value — an unfilled field leaves no heading, no box and no caption
     * behind, and with all three empty the block itself is never opened.
     */
    $scope      = $doc['purpose'] ?? null;
    $structure  = $doc['structure_description'] ?? null;
    $photo      = $doc['structure_image'] ?? null;
    ?>
    <?php if (!empty($scope) || !empty($structure) || !empty($photo)): ?>
        <div class="details">
            <?php if (!empty($scope) || !empty($structure)): ?>
                <div class="details-text">
                    <?php if (!empty($scope)): ?>
                        <div class="detail">
                            <h4><?= esc($l['scope_of_work']) ?></h4>
                            <p><?= esc($scope) ?></p>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($structure)): ?>
                        <div class="detail">
                            <h4><?= esc($l['property_description']) ?></h4>
                            <p><?= esc($structure) ?></p>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <?php if (!empty($photo)): ?>
                <figure class="details-photo">
                    <img src="<?= esc($photo) ?>" alt="">
                    <figcaption><?= esc($l['property_photo']) ?></figcaption>
                </figure>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <table class="items">
        <thead>
            <tr>
                <th style="width:48%"><?= esc($l['item']) ?></th>
                <th class="num"><?= esc($l['qty']) ?></th>
                <th><?= esc($l['unit']) ?></th>
                <?php if ($showP): ?>
                    <th class="num"><?= esc($l['unit_price']) ?></th>
                    <?php if ($hasDiscount): ?><th class="num"><?= esc($l['discount']) ?></th><?php endif; ?>
                    <th class="num"><?= esc($l['line_total']) ?></th>
                <?php endif; ?>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($doc['items'])): ?>
                <tr><td colspan="<?= $colCount ?>" class="empty"><?= esc($l['no_items']) ?></td></tr>
            <?php endif; ?>
            <?php foreach ($groups as $room => $items): ?>
                <?php if ($showGroups): ?>
                    <tr class="group-row"><td colspan="<?= $colCount ?>"><?= esc($room !== '' ? $room : $l['general']) ?></td></tr>
                <?php endif; ?>
                <?php foreach ($items as $item): ?>
                    <tr>
                        <td>
                            <div class="item-name"><?= esc($item['name']) ?><?php if (!empty($item['element']) && $item['element'] !== $item['name']): ?> <span class="min-flag">· <?= esc($item['element']) ?></span><?php endif; ?></div>
                            <?php if (!empty($item['description'])): ?><div class="item-desc"><?= esc($item['description']) ?></div><?php endif; ?>
                            <?php if (!empty($item['client_note'])): ?><div class="item-note"><?= esc($item['client_note']) ?></div><?php endif; ?>
                        </td>
                        <td class="num"><?= esc($qty($item['qty'])) ?></td>
                        <td><?= esc($item['unit_label']) ?></td>
                        <?php if ($showP): ?>
                            <td class="num"><?= esc($money($item['unit_price'])) ?></td>
                            <?php if ($hasDiscount): ?>
                                <td class="num"><?= $item['discount_pct'] > 0 ? esc(rtrim(rtrim(number_format($item['discount_pct'], 2), '0'), '.') . '%') : '' ?></td>
                            <?php endif; ?>
                            <td class="num">
                                <?= esc($money($item['line_total'])) ?>
                                <?php if (!empty($item['min_applied'])): ?><div class="min-flag"><?= esc($l['minimum_charge']) ?></div><?php endif; ?>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </tbody>
    </table>

    <?php if ($showP): ?>
        <table class="totals">
            <tr><td><?= esc($l['subtotal']) ?></td><td class="num"><?= esc($money($doc['subtotal'])) ?></td></tr>
            <tr>
                <td><?= esc($doc['tax_label']) ?> (<?= esc(rtrim(rtrim(number_format($doc['tax_rate'], 3), '0'), '.')) ?>%)</td>
                <td class="num"><?= esc($money($doc['tax_amount'])) ?></td>
            </tr>
            <tr class="grand"><td><?= esc($l['grand_total']) ?></td><td class="num"><?= esc($money($doc['total'])) ?></td></tr>
        </table>
    <?php endif; ?>

    <?php if (!empty($doc['cancel_reason'])): ?>
        <div class="block"><h4><?= esc($l['cancel_reason']) ?></h4><p><?= esc($doc['cancel_reason']) ?></p></div>
    <?php endif; ?>
    <?php if (!empty($doc['notes'])): ?>
        <div class="block"><h4><?= esc($l['notes']) ?></h4><p><?= esc($doc['notes']) ?></p></div>
    <?php endif; ?>
    <?php if (!empty($doc['terms'])): ?>
        <div class="block"><h4><?= esc($l['terms']) ?></h4><p><?= esc($doc['terms']) ?></p></div>
    <?php endif; ?>

    <?php if ($doc['mode'] === 'quote' || $doc['kind'] === 'invoice'): ?>
        <div class="signatures">
            <div class="sig">
                <div class="sig-box">
                    <?php if (!empty($doc['contractor_signature'])): ?><img src="<?= $doc['contractor_signature'] ?>" alt=""><?php endif; ?>
                </div>
                <div class="sig-line"><?= esc($l['contractor_signature']) ?><?= !empty($c['person']) ? ' — ' . esc($c['person']) : '' ?></div>
            </div>
            <?php if ($doc['kind'] !== 'invoice'): ?>
                <div class="sig">
                    <div class="sig-box">
                        <?php if (!empty($doc['client_signature'])): ?><img src="<?= $doc['client_signature'] ?>" alt=""><?php endif; ?>
                    </div>
                    <div class="sig-line">
                        <?= esc($l['client_signature']) ?>
                        <?php if (!empty($doc['client_signed_name'])): ?> — <?= esc($doc['client_signed_name']) ?><?php endif; ?>
                        <?php if (!empty($doc['signed_at'])): ?> · <?= esc($l['signed_on']) ?> <?= esc($date($doc['signed_at'])) ?><?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php /* The drawing, when the quote has one and the appendix is switched on. */ ?>
    <?php if (!empty($doc['drawing'])): ?>
        <div class="appendix">
            <h2><?= esc($l['appendix_drawing']) ?></h2>
            <p><?= esc($l['appendix_drawing_note']) ?></p>
            <div class="appendix-figure">
                <img src="<?= $doc['drawing'] ?>" alt="">
            </div>
        </div>
    <?php endif; ?>
</body>

</html>

<?php $reportTheme = report_theme($organization ?? null); ?>
<!DOCTYPE html>
<html lang="en" dir="ltr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= esc($report['title'] ?? 'Response Report') ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Rubik:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-color: <?= esc($reportTheme['primary']) ?>;
            --primary-dark: <?= esc($reportTheme['dark']) ?>;
            --text-color: #212121;
            --text-secondary: #757575;
            --border-color: #E0E0E0;
            --bg-light: #F5F5F5;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Rubik', 'Arial', sans-serif;
            direction: ltr;
            font-size: 10pt;
            color: var(--text-color);
            background: #fff;
            line-height: 1.6;
        }

        /* ===== Page container ===== */
        .page-container {
            padding: 0px 30px 40px;
        }

        /* ===== Report Header ===== */
        .report-header {
            text-align: center;
            margin-bottom: 28px;
            border-bottom: 3px solid var(--primary-color);
        }

        .report-title {
            font-size: 20pt;
            font-weight: 700;
            line-height: 30px;
            color: var(--primary-color);
        }

        .report-subtitle {
            font-size: 10pt;
            color: #666;
            /* margin-bottom: 15px; */
        }

        .report-meta {
            display: flex;
            justify-content: center;
            gap: 28px;
            margin-top: 12px;
            font-size: 9pt;
            color: #555;
        }

        .report-meta-item strong {
            color: var(--primary-color);
        }

        /* ===== Header Info Grid (matching regular report) ===== */
        .header-info {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
            margin-bottom: 20px;
        }

        .header-info-item {
            display: flex;
            flex-direction: column;
            gap: 5px;
            border: 1px solid #d3d3d3;
            padding: 9px;
            border-radius: 10px;
        }

        .header-info-item.wide {
            grid-column: 1 / -1;
        }

        .header-info-label {
            font-weight: 600;
            color: var(--text-secondary);
            min-width: 5px;
        }

        .header-info-value {
            color: var(--text-color);
        }

        /* ===== Info Boxes (matching regular report) ===== */
        .info-box {
            background: var(--bg-light);
            border: 1px solid var(--border-color);
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 20px;
        }

        .info-box-title {
            font-size: 12pt;
            font-weight: 600;
            color: var(--primary-color);
            border-bottom: 1px solid var(--border-color);
            padding-bottom: 8px;
            margin-bottom: 10px;
        }

        .structure-image-section {
            margin: 20px 0 24px;
            page-break-inside: avoid;
            break-inside: avoid;
        }

        .structure-image-title {
            text-align: center;
            font-size: 12pt;
            font-weight: 600;
            color: var(--primary-color);
            border-bottom: 1px solid var(--border-color);
            padding-bottom: 8px;
            margin-bottom: 15px;
        }

        .structure-image {
            width: 35%;
            height: auto;
            margin: 0 auto;
            border: 0;
            border-radius: 0;
            display: block;
            object-fit: contain;
        }

        /* ===== Summary Bar ===== */
        .summary-bar {
            background: linear-gradient(135deg, #f8f9fa, #eef2ff);
            border: 1px solid #d0d7f5;
            border-radius: 10px;
            padding: 14px 20px;
            margin-bottom: 28px;
            display: flex;
            gap: 30px;
            align-items: center;
            justify-content: center;
        }

        .summary-item {
            text-align: center;
        }

        .summary-item .value {
            font-size: 20pt;
            font-weight: 700;
            color: var(--primary-color);
            display: block;
        }

        .summary-item .label {
            font-size: 8pt;
            color: #888;
        }

        /* ===== Claims ===== */
        .claims-heading {
            font-size: 12pt;
            font-weight: 700;
            color: var(--primary-color);
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 3px double var(--primary-color);
            letter-spacing: 0.5px;
            page-break-after: avoid;
            break-after: avoid;
        }

        .claim-block {
            /* border: 1px solid #90A4AE; */
            border-top: 4px solid var(--primary-color);
            border-radius: 0 0 6px 6px;
            margin-bottom: 24px;
            overflow: hidden;
            page-break-inside: avoid;
            /* box-shadow: 0 2px 6px rgba(0, 0, 0, 0.09); */
        }

        .claim-header {
            background: var(--primary-color);
            color: #fff;
            padding: 11px 18px;
            display: flex;
            align-items: center;
            gap: 14px;
        }

        .claim-number {
            background: rgba(255, 255, 255, 0.14);
            color: #fff;
            border: 1px solid rgba(255, 255, 255, 0.35);
            border-radius: 3px;
            width: 30px;
            height: 30px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 12pt;
            flex-shrink: 0;
        }

        .claim-header-label {
            font-size: 10pt;
            font-weight: 500;
            color: rgba(255, 255, 255, 0.80);
            letter-spacing: 0.8px;
        }

        .claim-body {
            padding: 14px 16px;
        }

        /* Claim content section */
        .section-label {
            font-size: 12pt;
            font-weight: 700;
            color: var(--primary-color);
            letter-spacing: 1.4px;
            text-transform: uppercase;
            border-left: 3px solid var(--primary-color);
            padding-left: 9px;
            margin-bottom: 10px;
        }

        .section-content {
            font-size: 10.5pt;
            color: #1C1C1C;
            line-height: 1.75;
            margin-bottom: 0;
        }

        /* Claim image (screenshot) */
        .claim-image-wrap {
            text-align: center;
            margin-bottom: 14px;
        }

        .claim-image-wrap img {
            max-width: 90%;
            max-height: 260px;
            border: 1px solid #ccc;
            border-radius: 6px;
            object-fit: contain;
        }

        .issue-section-title {
            font-size: 14pt;
            font-weight: 600;
            color: #424242;
            margin-bottom: 8px;
            padding-bottom: 5px;
            border-bottom: 1px solid var(--border-color);
        }

        /* Standard (inside response) */
        .standard-box {
            border: 1px solid #d0d7f5;
            border-radius: 8px;
            padding: 12px 14px;
            font-size: 9pt;
            color: #444;
            margin-top: 12px;
            page-break-inside: avoid;
            break-inside: avoid;
        }

        .standard-box .issue-section-title {
            margin-bottom: 10px;
        }

        .standard-box .std-label {
            font-weight: 600;
            color: var(--primary-dark);
        }

        .standard-img {
            display: block;
            max-width: 100%;
            max-height: 180px;
            margin-top: 8px;
            border-radius: 4px;
            object-fit: contain;
        }

        /* Response */
        .response-section {
            padding: 14px 16px;
            margin-top: 4px;
        }

        .response-label {
            font-size: 12pt;
            font-weight: 700;
            color: #1B5E20;
            letter-spacing: 1.4px;
            text-transform: uppercase;
            border-left: 3px solid #2E7D32;
            padding-left: 9px;
            margin-bottom: 5px;
        }

        .response-text {
            font-size: 10.5pt;
            color: #1C1C1C;
            line-height: 1.75;
            margin-bottom: 15px;
        }

        .claim-location-box {
            font-size: 10pt;
            color: #333;
            background: transparent;
            padding: 6px 10px;
            border-radius: 4px;
            margin-bottom: 12px;
        }

        .claim-location-label {
            font-weight: 700;
            color: #1B5E20;
            margin-right: 6px;
        }

        .claim-location-text {
            color: #333;
        }

        .response-images {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
            margin-top: 10px;
        }

        .response-img-wrap {
            display: flex;
            flex-direction: column;
            position: relative;
        }

        .response-img-wrap img {
            width: 100%;
            height: 230px;
            border: 1px solid #d0d7f5;
            border-radius: 6px;
            object-fit: cover;
        }

        .image-caption {
            font-size: 9pt;
            color: #ffffff;
            text-align: center;
            padding: 4px 6px;
            background: rgba(16, 16, 16, 0.65);
            position: absolute;
            bottom: 0;
            width: 100%;
            border-radius: 0 0 6px 6px;
        }

        /* No response */
        .no-response {
            font-size: 9pt;
            color: #aaa;
            font-style: italic;
        }

        .divider {
            border: none;
            border-top: 1px solid #CFD8DC;
            margin: 16px 0;
        }

        /* ===== Cost Section ===== */
        .cost-section {
            background: #FAFAFA;
            border: 1px solid #CCCCCC;
            padding: 6px 12px;
            border-radius: 6px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 10px;
            margin-bottom: 8px;
        }

        .cost-details {
            display: flex;
            flex-direction: column;
            gap: 2px;
        }

        .cost-label {
            font-weight: 600;
            font-size: 8pt;
            color: #555555;
        }

        .cost-breakdown {
            font-size: 8pt;
            color: #888888;
        }

        .cost-value {
            font-weight: 700;
            font-size: 12pt;
            color: #212121;
        }

        /* ===== Cost Estimate Table ===== */
        .cost-estimate-table {
            width: 100%;
            border-collapse: collapse;
            margin: 15px 0;
            background: white;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }

        .cost-estimate-table thead {
            background: #FFC107;
            color: var(--text-color);
        }

        .cost-estimate-table th {
            padding: 12px;
            text-align: center;
            font-weight: 600;
            border: 1px solid #bf9c32;
        }

        .cost-estimate-table td {
            padding: 3px 12px;
            text-align: left;
            border: 1px solid #ddd;
        }

        .cost-estimate-table tbody tr:nth-child(even) {
            background: #f9f9f9;
        }

        .cost-estimate-table tfoot {
            font-weight: 600;
        }

        .cost-estimate-table tfoot td {
            padding: 5px 12px;
            background: #f5f5f5;
        }

        .cost-estimate-table .total-row {
            background: #FFF3E0 !important;
            font-size: 12pt;
        }

        .cost-estimate-table .supervision-row {
            background: #E3F2FD !important;
        }

        .cost-estimate-table .vat-row {
            background: #C5E1A5 !important;
            font-size: 13pt;
            font-weight: 700;
        }

        /* ===== Summary Section (end of report) ===== */
        .summary-section {
            margin-top: 30px;
            page-break-before: always;
            break-before: always;
        }

        .summary-title {
            font-size: 24pt;
            color: var(--primary-color);
            margin-bottom: 30px;
            text-align: center;
            font-weight: 700;
            border-bottom: 2px solid var(--primary-color);
            padding-bottom: 15px;
        }

        .summary-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 15px;
        }

        .summary-card {
            background: var(--bg-light);
            border: 1px solid var(--border-color);
            border-radius: 8px;
            padding: 15px;
            text-align: center;
        }

        .summary-card-value {
            font-size: 24pt;
            font-weight: 700;
            color: var(--primary-color);
            line-height: 45px;
        }

        .summary-card-label {
            font-size: 10pt;
            color: var(--text-secondary);
        }

        /* ===== Signature ===== */
        .signature-section {
            margin-top: 40px;
            display: flex;
            justify-content: space-between;
            gap: 30px;
            page-break-inside: avoid;
            break-inside: avoid;
        }

        .signature-box {
            flex: 1;
            text-align: center;
        }

        .signature-line {
            border-bottom: 1px solid var(--text-color);
            height: 60px;
            margin-bottom: 10px;
        }

        .signature-image {
            max-height: 50px;
            max-width: 150px;
            margin-bottom: 10px;
        }

        .signature-label {
            font-size: 10pt;
            color: var(--text-secondary);
        }
    </style>
</head>

<body>
    <div class="page-container">

        <!-- Report Header -->
        <div class="report-header">
            <div class="report-title"><?= esc($report['title'] ?? 'Response Report') ?></div>
            <div class="report-subtitle">Response Report to Inspection Findings</div>
            <div class="report-meta">
                <?php if (!empty($user['first_name']) || !empty($user['last_name'])): ?>
                    <div class="report-meta-item">
                        <strong>Produced by:</strong> <?= esc(trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''))) ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- BaseInfo - Header Info Grid (same style as regular report) -->
        <?php
        $hasBaseInfo = !empty($report['client_name']) || !empty($report['phone']) || !empty($report['purpose'])
            || !empty($report['address']) || !empty($report['visit_date']) || !empty($report['revisit_date'])
            || !empty($report['editor_name'])
            || !empty($report['inspector_name']);
        ?>
        <?php if ($hasBaseInfo): ?>
            <div class="header-info">
                <?php if (!empty($report['client_name'])): ?>
                    <div class="header-info-item">
                        <span class="header-info-label">Client:</span>
                        <span class="header-info-value"><?= esc($report['client_name']) ?></span>
                    </div>
                <?php endif; ?>

                <?php if (!empty($report['address'])): ?>
                    <div class="header-info-item">
                        <span class="header-info-label">Address:</span>
                        <span class="header-info-value"><?= esc($report['address']) ?></span>
                    </div>
                <?php endif; ?>

                <?php if (!empty($report['phone'])): ?>
                    <div class="header-info-item">
                        <span class="header-info-label">Phone:</span>
                        <span class="header-info-value"><?= esc($report['phone']) ?></span>
                    </div>
                <?php endif; ?>

                <?php if (!empty($report['editor_name'])): ?>
                    <div class="header-info-item">
                        <span class="header-info-label">Report Editor:</span>
                        <span class="header-info-value"><?= esc($report['editor_name']) ?></span>
                    </div>
                <?php endif; ?>

                <?php if (!empty($report['inspector_name'])): ?>
                    <div class="header-info-item">
                        <span class="header-info-label">Inspector Name:</span>
                        <span class="header-info-value"><?= esc($report['inspector_name']) ?></span>
                    </div>
                <?php endif; ?>

                <?php if (!empty($report['visit_date'])): ?>
                    <div class="header-info-item">
                        <span class="header-info-label">Visit Date:</span>
                        <span class="header-info-value"><?= date('d/m/Y', strtotime($report['visit_date'])) ?></span>
                    </div>
                <?php endif; ?>

                <?php if (!empty($report['revisit_date'])): ?>
                    <div class="header-info-item">
                        <span class="header-info-label">Revisit Date:</span>
                        <span class="header-info-value"><?= date('d/m/Y', strtotime($report['revisit_date'])) ?></span>
                    </div>
                <?php endif; ?>

                <?php if (!empty($report['purpose'])): ?>
                    <div class="header-info-item wide">
                        <span class="header-info-label">Inspection Purpose:</span>
                        <span class="header-info-value"><?= nl2br(esc($report['purpose'])) ?></span>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <!-- Testimony (same style as regular report) -->
        <?php if (!empty($report['include_testimony']) && $report['include_testimony'] != '0' && !empty($report['testimony_text'])): ?>
            <div class="info-box">
                <div class="info-box-title">Testimony</div>
                <p><?= nl2br(esc($report['testimony_text'])) ?></p>
            </div>
        <?php endif; ?>

        <!-- Structure Description -->
        <?php if (!empty($report['structure_description'])): ?>
            <div class="info-box">
                <div class="info-box-title">Structure Description</div>
                <p><?= nl2br(esc($report['structure_description'])) ?></p>
            </div>
        <?php endif; ?>

        <!-- Structure Image -->
        <?php if (!empty($report['structure_image'])): ?>
            <div class="structure-image-section">
                <div class="structure-image-title">Structure Image</div>
                <img class="structure-image" src="<?= esc($report['structure_image']) ?>" alt="Structure Image" />
            </div>
        <?php endif; ?>

        <!-- Documents Reviewed -->
        <?php if (!empty($report['documents_reviewed'])): ?>
            <div class="info-box">
                <div class="info-box-title">Documents Reviewed</div>
                <p><?= nl2br(esc($report['documents_reviewed'])) ?></p>
            </div>
        <?php endif; ?>

        <!-- Inspector Fixed Details (from report settings) -->
        <?php
        $shouldShowInspectorDetails = !empty($report['show_inspector_details']) && !empty($reportSettings);
        $hasInspectorSettings = $shouldShowInspectorDetails && (
            !empty($reportSettings['education']) ||
            !empty($reportSettings['experience']) ||
            !empty($reportSettings['professional_tools']) ||
            !empty($reportSettings['inspection_principles']) ||
            !empty($reportSettings['additional_notes'])
        );
        ?>
        <?php if ($hasInspectorSettings): ?>
            <?php if (!empty($reportSettings['education'])): ?>
                <div class="info-box">
                    <div class="info-box-title">Education Details</div>
                    <p><?= nl2br(esc($reportSettings['education'])) ?></p>
                </div>
            <?php endif; ?>
            <?php if (!empty($reportSettings['experience'])): ?>
                <div class="info-box">
                    <div class="info-box-title">Relevant Experience</div>
                    <p><?= nl2br(esc($reportSettings['experience'])) ?></p>
                </div>
            <?php endif; ?>
            <?php if (!empty($reportSettings['professional_tools'])): ?>
                <div class="info-box">
                    <div class="info-box-title">Professional Tools Used During Inspection</div>
                    <p><?= nl2br(esc($reportSettings['professional_tools'])) ?></p>
                </div>
            <?php endif; ?>
            <?php if (!empty($reportSettings['inspection_principles'])): ?>
                <div class="info-box">
                    <div class="info-box-title">Inspection Principles</div>
                    <p><?= nl2br(esc($reportSettings['inspection_principles'])) ?></p>
                </div>
            <?php endif; ?>
            <?php if (!empty($reportSettings['additional_notes'])): ?>
                <div class="info-box">
                    <div class="info-box-title">Additional Notes</div>
                    <p><?= nl2br(esc($reportSettings['additional_notes'])) ?></p>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <!-- Claims List -->
        <?php
        // Filter handled claims out of the report
        $showHandledIssues = !empty($reportSettings['show_handled_issues']);
        $visibleClaims = array_values(array_filter($claims ?? [], function ($c) use ($showHandledIssues) {
            return $showHandledIssues || !in_array($c['status'] ?? '', ['handled', 'completed']);
        }));
        ?>
        <?php if (!empty($visibleClaims)): ?>
            <div class="claims-heading">My Response to the Claims</div>

            <?php foreach ($visibleClaims as $index => $claim): ?>
                <div class="claim-block">
                    <!-- Claim Header -->
                    <div class="claim-header">
                        <?php if (!empty($report['numbering_enabled'])): ?>
                            <div class="claim-number"><?= $index + 1 ?></div>
                        <?php endif; ?>
                        <!-- <div class="claim-header-label">Claim <?= $index + 1 ?></div> -->
                    </div>

                    <!-- Claim Body -->
                    <div class="claim-body">

                        <!-- CLAIM SECTION: text or image only -->
                        <div class="section-label">Claim</div>

                        <?php if ($claim['type'] === 'image' && !empty($claim['content_image_base64'])): ?>
                            <div class="claim-image-wrap">
                                <img src="<?= $claim['content_image_base64'] ?>" alt="Claim <?= $index + 1 ?>">
                            </div>
                        <?php elseif ($claim['type'] === 'image' && !empty($claim['content_image_path'])): ?>
                            <div class="claim-image-wrap">
                                <img src="<?= esc(base_url($claim['content_image_path'])) ?>" alt="Claim <?= $index + 1 ?>">
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($claim['content_text'])): ?>
                            <div class="section-content"><?= nl2br(esc($claim['content_text'])) ?></div>
                        <?php endif; ?>


                        <hr class="divider">

                        <!-- RESPONSE SECTION: response text + standards + images -->
                        <div class="response-section">
                            <div class="response-label">Response</div>

                            <?php if (!empty($claim['response_text'])): ?>
                                <div class="response-text"><?= nl2br(esc($claim['response_text'])) ?></div>
                            <?php else: ?>
                                <div class="no-response">No response was entered for this claim</div>
                            <?php endif; ?>

                            <!-- Location -->
                            <?php if (!empty($claim['location'])): ?>
                                <div class="claim-location-box">
                                    <span class="claim-location-label">Location:</span>
                                    <span class="claim-location-text"><?= nl2br(esc($claim['location'])) ?></span>
                                </div>
                            <?php endif; ?>

                            <!-- Response images (inside response) -->
                            <?php if (!empty($claim['images'])): ?>
                                <h4 class="issue-section-title">Images:</h4>
                                <div class="response-images">
                                    <?php foreach ($claim['images'] as $img): ?>
                                        <div class="response-img-wrap">
                                            <?php if (!empty($img['image_base64'])): ?>
                                                <img src="<?= $img['image_base64'] ?>" alt="Response image">
                                            <?php elseif (!empty($img['image_path'])): ?>
                                                <img src="<?= esc(base_url($img['image_path'])) ?>" alt="Response image">
                                            <?php endif; ?>
                                            <?php if (!empty($img['caption'])): ?>
                                                <div class="image-caption"><?= esc($img['caption']) ?></div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>


                            <!-- Standards (inside response) -->
                            <?php if (!empty($claim['custom_standard']) || !empty($claim['standards'])): ?>
                                <div class="standard-box">
                                    <h4 class="issue-section-title">Standards and Professional Rules:</h4>

                                    <?php if (!empty($claim['custom_standard'])): ?>
                                        <p><?= nl2br(esc($claim['custom_standard'])) ?></p>
                                    <?php endif; ?>

                                    <?php if (!empty($claim['standards'])): ?>
                                        <?php foreach ($claim['standards'] as $std): ?>
                                            <?php $stdText = $std['standard_text'] ?? $std['standard_name'] ?? ''; ?>
                                            <?php if (!empty($stdText)): ?>
                                                <p><span class="std-label">Standard: </span><?= esc($stdText) ?></p>
                                            <?php endif; ?>
                                            <?php if (!empty($std['standard_image'])): ?>
                                                <?php $stdImg = $std['standard_image']; ?>
                                                <?php if (str_starts_with($stdImg, 'data:')): ?>
                                                    <img class="standard-img" src="<?= $stdImg ?>" alt="Standard image">
                                                <?php else: ?>
                                                    <img class="standard-img" src="<?= esc(base_url($stdImg)) ?>" alt="Standard image">
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>


                            <!-- Cost -->
                            <?php if (!empty($claim['has_cost']) && !empty($claim['price_per_unit'])): ?>
                                <div class="cost-section">
                                    <div class="cost-details">
                                        <span class="cost-label">Estimated Cost:</span>
                                        <?php if (!empty($claim['quantity']) && $claim['quantity'] > 1): ?>
                                            <span class="cost-breakdown">
                                                <?= number_format($claim['price_per_unit'], 2) ?> ₪ × <?= $claim['quantity'] ?> <?= esc($claim['unit'] ?? 'units') ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <span class="cost-value">
                                        <?= number_format($claim['price_per_unit'] * ($claim['quantity'] ?? 1), 2) ?> ₪
                                    </span>
                                </div>
                            <?php endif; ?>


                        </div>

                    </div>
                </div>
            <?php endforeach; ?>

        <?php else: ?>
            <div style="text-align:center;padding:40px;color:#999;">No claims in this report</div>
        <?php endif; ?>

        <!-- Cost Estimate Table + Summary (matching regular report) -->
        <?php
        $claimsWithCost = array_filter($visibleClaims, fn($c) => !empty($c['has_cost']) && !empty($c['price_per_unit']));
        $grandTotal = array_reduce($claimsWithCost, fn($carry, $c) => $carry + ($c['price_per_unit'] * ($c['quantity'] ?? 1)), 0);
        $claimCountEnd = count($visibleClaims);
        $withResponseEnd = array_filter($visibleClaims, fn($c) => !empty($c['response_text']));
        ?>
        <?php if ($claimCountEnd > 0): ?>
            <section class="summary-section">
                <h2 class="summary-title">Report Summary</h2>

                <?php if (!empty($claimsWithCost)): ?>
                    <h3 style="font-size: 18pt; color: #424242; margin-bottom: 20px; text-align: center; font-weight: 500;">Cost Estimate</h3>
                    <table class="cost-estimate-table">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Description</th>
                                <th>Quantity</th>
                                <th>Unit</th>
                                <th>Price Per Unit</th>
                                <th>Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($claimsWithCost as $c): ?>
                                <?php
                                $desc = $c['content_text'] ?? '';
                                $words = $desc !== '' ? preg_split('/\s+/u', trim($desc)) : [];
                                $preview = implode(' ', array_slice($words, 0, 12));
                                if (count($words) > 12) $preview .= '...';
                                if ($preview === '') $preview = 'Claim ' . $c['display_order'];
                                ?>
                                <tr>
                                    <td style="text-align:center"><?= (int)$c['display_order'] ?></td>
                                    <td><?= esc($preview) ?></td>
                                    <td style="text-align:center"><?= esc($c['quantity'] ?? 1) ?></td>
                                    <td style="text-align:center"><?= esc($c['unit'] ?? 'Unit') ?></td>
                                    <td style="text-align:center"><?= number_format($c['price_per_unit'], 2) ?> ₪</td>
                                    <td style="text-align:center"><?= number_format($c['price_per_unit'] * ($c['quantity'] ?? 1), 2) ?> ₪</td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <?php
                            $supervisionPercent = $reportSettings['supervision_percent'] ?? 10;
                            $batzamPercent = $reportSettings['batzam_percent'] ?? 0;
                            $vatPercent = $reportSettings['vat_percent'] ?? 18;
                            $afterSupervision = $grandTotal * (1 + $supervisionPercent / 100);
                            $afterBatzam = $afterSupervision * (1 + $batzamPercent / 100);
                            $finalTotal = $afterBatzam * (1 + $vatPercent / 100);
                            ?>
                            <tr class="total-row">
                                <td colspan="5" style="text-align:left">Total Cost</td>
                                <td style="text-align:center"><?= number_format($grandTotal, 2) ?> ₪</td>
                            </tr>
                            <?php if ($supervisionPercent > 0): ?>
                                <tr class="supervision-row">
                                    <td colspan="5" style="text-align:left">Total costs after supervision (<?= $supervisionPercent ?>%)</td>
                                    <td style="text-align:center"><?= number_format($afterSupervision, 2) ?> ₪</td>
                                </tr>
                            <?php endif; ?>
                            <?php if ($batzamPercent > 0): ?>
                                <tr class="supervision-row">
                                    <td colspan="5" style="text-align:left">Total costs after Batz"am (<?= $batzamPercent ?>%)</td>
                                    <td style="text-align:center"><?= number_format($afterBatzam, 2) ?> ₪</td>
                                </tr>
                            <?php endif; ?>
                            <tr class="vat-row">
                                <td colspan="5" style="text-align:left">Total costs including VAT (<?= $vatPercent ?>%)</td>
                                <td style="text-align:center"><?= number_format($finalTotal, 2) ?> ₪</td>
                            </tr>
                        </tfoot>
                    </table>
                <?php endif; ?>

                <?php if (empty($reportSettings['hide_summary_boxes'])): ?>
                    <div class="summary-grid">
                        <div class="summary-card">
                            <div class="summary-card-value"><?= $claimCountEnd ?></div>
                            <div class="summary-card-label">Total Claims</div>
                        </div>
                        <div class="summary-card">
                            <div class="summary-card-value"><?= count($withResponseEnd) ?></div>
                            <div class="summary-card-label">With Response</div>
                        </div>
                        <div class="summary-card">
                            <div class="summary-card-value"><?= $claimCountEnd - count($withResponseEnd) ?></div>
                            <div class="summary-card-label">Awaiting Response</div>
                        </div>
                    </div>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <!-- Notes (end of report, after claims) -->
        <?php if (!empty($report['notes'])): ?>
            <div class="info-box" style="margin-top: 20px;">
                <div class="info-box-title">Notes</div>
                <p><?= nl2br(esc($report['notes'])) ?></p>
            </div>
        <?php endif; ?>

        <!-- Signature Section -->
        <?php $hasSettingsSignature = !empty($reportSettings['signature']); ?>
        <?php $hasClientSignature = !empty($report['client_signature']); ?>
        <?php if ($hasSettingsSignature || $hasClientSignature): ?>
            <section class="signature-section">
                <!-- Report editor signature (from the report settings) -->
                <div class="signature-box">
                    <div class="signature-line">
                        <?php if ($hasSettingsSignature): ?>
                            <img src="<?= $reportSettings['signature'] ?>" alt="Report Editor Signature" class="signature-image" onerror="this.style.display='none'">
                        <?php endif; ?>
                    </div>
                    <div class="signature-label">Report Editor Signature</div>
                </div>
                <!-- Client signature -->
                <?php if ($hasClientSignature): ?>
                    <div class="signature-box">
                        <div class="signature-line">
                            <?php if (str_starts_with($report['client_signature'], 'data:')): ?>
                                <img src="<?= $report['client_signature'] ?>" alt="Client Signature" class="signature-image" onerror="this.style.display='none'">
                            <?php else: ?>
                                <img src="<?= esc(base_url($report['client_signature'])) ?>" alt="Client Signature" class="signature-image" onerror="this.style.display='none'">
                            <?php endif; ?>
                        </div>
                        <div class="signature-label">Client Signature</div>
                    </div>
                <?php endif; ?>
            </section>
        <?php endif; ?>

    </div>
</body>

</html>
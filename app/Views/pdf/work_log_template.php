<?php $reportTheme = report_theme($organization ?? null); ?>
<!DOCTYPE html>
<html lang="en" dir="ltr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=1200">
    <title><?= esc($workLog['project_name'] ?? 'Work Log') ?></title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Rubik:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
        :root {
            --primary-color: <?= esc($reportTheme['primary']) ?>;
            --primary-dark: <?= esc($reportTheme['dark']) ?>;
            --primary-light: <?= esc($reportTheme['light']) ?>;
            --text-color: #212121;
            --text-secondary: #757575;
            --border-color: #E0E0E0;
            --bg-light: #F5F5F5;
            --bg-white: #FFFFFF;
            --font-family: 'Rubik', 'Assistant', 'Arial', sans-serif;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: var(--font-family);
            font-size: 11pt;
            line-height: 1.6;
            color: var(--text-color);
            background: var(--bg-white);
            direction: ltr;
            margin: 0;
            padding: 20px 30px;
        }

        @page {
            margin-top: 40mm;
            margin-bottom: 15mm;
            margin-left: 15mm;
            margin-right: 15mm;
        }

        /* =========================================
           Header
           ========================================= */
        .report-header {
            margin-bottom: 20px;
        }

        .header-top {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 15px;
        }

        .report-title {
            text-align: center;
            flex: 1;
        }

        .report-title h1 {
            color: var(--primary-color);
            font-size: 24pt;
            font-weight: 700;
            margin-bottom: 5px;
        }

        .report-meta {
            font-size: 10pt;
            color: var(--text-secondary);
        }

        .header-info {
            margin-bottom: 4px;
        }

        .info-two-col {
            display: flex;
            gap: 30px;
        }

        .info-two-col .info-grid {
            flex: 1;
        }

        .info-grid {
            display: table;
            width: 100%;
            border-collapse: collapse;
        }

        .info-row {
            display: table-row;
        }

        .info-label {
            display: table-cell;
            font-weight: 600;
            font-size: 10pt;
            color: var(--text-secondary);
            padding: 5px 10px;
            width: 150px;
            vertical-align: middle;
            border-bottom: 1px solid #f0f0f0;
        }

        .info-value {
            display: table-cell;
            font-size: 10pt;
            padding: 5px 10px;
            vertical-align: middle;
            border-bottom: 1px solid #f0f0f0;
            white-space: nowrap;
        }

        .header-info-item.wide {
            grid-column: 1 / -1;
        }

        .header-info-label {
            font-weight: 600;
            color: var(--text-secondary);
        }

        .header-info-value {
            color: var(--text-color);
        }

        /* =========================================
           Section Titles
           ========================================= */
        .section-title {
            font-size: 13pt;
            font-weight: 700;
            color: var(--primary-dark);
            margin: 18px 0 10px;
            padding-bottom: 4px;
            border-bottom: 2px solid var(--primary-color);
            display: inline-block;
        }

        .section-number {
            background: var(--primary-color);
            color: white;
            width: 24px;
            height: 24px;
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 12pt;
            font-weight: 700;
            margin-right: 8px;
            vertical-align: middle;
        }

        /* =========================================
           Section 1 - Workers
           ========================================= */
        .roles-section {
            margin-bottom: 12px;
        }

        .roles-grid {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
        }

        .role-item {
            background: var(--bg-light);
            border: 1px solid var(--border-color);
            border-radius: 6px;
            padding: 8px 14px;
            font-size: 10pt;
            flex: 1;
            min-width: 150px;
        }

        .role-item .role-title {
            font-weight: 600;
            color: var(--text-secondary);
            font-size: 9pt;
            margin-bottom: 2px;
        }

        .role-item .role-name {
            font-weight: 500;
            color: var(--text-color);
        }

        /* =========================================
           Workers Table - Section 3 (Additional Roles)
           ========================================= */
        .workers-table {
            width: 100%;
            border-collapse: collapse;
            margin: 10px 0 18px;
            font-size: 10pt;
        }

        .workers-table thead th {
            background: var(--primary-color);
            color: white;
            padding: 8px 10px;
            font-weight: 600;
            text-align: left;
            font-size: 10pt;
            border: 1px solid var(--primary-dark);
        }

        .workers-table tbody td {
            padding: 7px 10px;
            border: 1px solid var(--border-color);
            vertical-align: top;
        }

        .workers-table tbody tr:nth-child(even) {
            background: #FAFAFA;
        }

        /* =========================================
           Equipment & Materials - Section 4
           ========================================= */
        .equipment-section {
            background: var(--bg-light);
            border: 1px solid var(--border-color);
            border-radius: 6px;
            padding: 14px 18px;
            margin: 10px 0 18px;
            font-size: 10pt;
            line-height: 1.8;
            white-space: pre-wrap;
        }

        /* =========================================
           Notes - Section 5
           ========================================= */
        .notes-table {
            width: 100%;
            border-collapse: collapse;
            margin: 10px 0 18px;
            font-size: 10pt;
        }

        .notes-table thead th {
            background: var(--primary-color);
            color: white;
            padding: 8px 10px;
            font-weight: 600;
            text-align: left;
            font-size: 10pt;
            border: 1px solid var(--primary-dark);
        }

        .notes-table tbody td {
            padding: 7px 10px;
            border: 1px solid var(--border-color);
            vertical-align: top;
        }

        .notes-table tbody tr:nth-child(even) {
            background: #FAFAFA;
        }

        .note-image {
            max-width: 200px;
            max-height: 180px;
            border-radius: 5px;
            border: 1px solid var(--border-color);
            display: block;
            margin: 4px auto 0;
        }

        /* =========================================
           Signature Section
           ========================================= */
        .signature-section {
            margin-top: 30px;
            border-top: 2px solid var(--border-color);
            padding-top: 20px;
            display: flex;
            gap: 20px;
        }

        .signature-block {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
        }

        .signature-label {
            font-size: 10pt;
            font-weight: 600;
            color: var(--text-secondary);
            margin-bottom: 8px;
            width: 100%;
            text-align: center;
        }

        .signature-content {
            width: 100%;
            height: 80px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-bottom: 1.5px solid var(--text-color);
        }

        .signature-image {
            max-width: 100%;
            max-height: 75px;
            object-fit: contain;
        }

        /* =========================================
           Print Utilities
           ========================================= */
        .page-break {
            page-break-before: always;
        }

        @media print {
            body {
                padding: 0;
            }

            .workers-table thead th {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
        }
    </style>
</head>

<body>

    <!-- ====== Header ====== -->
    <header class="report-header">
        <div class="header-top">
            <div class="report-title">
                <h1>Work Log</h1>
                <div class="report-meta">
                    <?php if (!empty($workLog['project_name'])): ?>Project Name: <?= esc($workLog['project_name']) ?><?php endif; ?>
                    <?php if (!empty($workLog['file_name'])): ?> | File Name: <?= esc($workLog['file_name']) ?><?php endif; ?>
                </div>
            </div>
        </div>
        <div class="header-info">
            <div class="section-title">
                <span class="section-number">1</span>
                General Information
            </div>
            <div class="info-two-col">
                <div class="info-grid">
                    <div class="info-row">
                        <div class="info-label">Project Name</div>
                        <div class="info-value"><?= esc($workLog['project_name'] ?? '-') ?></div>
                    </div>
                    <div class="info-row">
                        <div class="info-label">Serial Number</div>
                        <div class="info-value"><?= esc($workLog['serial_number'] ?? '-') ?></div>
                    </div>
                    <div class="info-row">
                        <div class="info-label">Date</div>
                        <div class="info-value"><?php
                                                $dateFrom = !empty($workLog['log_date_from']) ? date('d/m/Y', strtotime($workLog['log_date_from'])) : '';
                                                $dateTo   = !empty($workLog['log_date_to'])   ? date('d/m/Y', strtotime($workLog['log_date_to']))   : '';
                                                if ($dateFrom && $dateTo && $dateFrom !== $dateTo) {
                                                    echo esc($dateFrom) . ' – ' . esc($dateTo);
                                                } elseif ($dateFrom) {
                                                    echo esc($dateFrom);
                                                } else {
                                                    echo '-';
                                                }
                                                ?></div>
                    </div>
                </div>
                <div class="info-grid">
                    <div class="info-row">
                        <div class="info-label">Work Hours on Site</div>
                        <div class="info-value"><?= esc($workLog['work_hours'] ?? '-') ?></div>
                    </div>
                    <div class="info-row">
                        <div class="info-label">Address</div>
                        <div class="info-value"><?= esc($workLog['address'] ?? '-') ?></div>
                    </div>
                    <div class="info-row">
                        <div class="info-label">Weather</div>
                        <div class="info-value"><?= esc($workLog['weather'] ?? '-') ?></div>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <!-- ====== Section 2: Workers ====== -->
    <?php if (!empty($workLog['project_manager']) || !empty($workLog['site_manager']) || !empty($workLog['additional_roles'])): ?>
        <div>
            <div class="section-title">
                <span class="section-number">2</span>
                Workers
            </div>

            <div class="roles-grid">
                <?php if (!empty($workLog['project_manager'])): ?>
                    <div class="role-item">
                        <div class="role-title">Project Manager</div>
                        <div class="role-name"><?= nl2br(esc($workLog['project_manager'])) ?></div>
                    </div>
                <?php endif; ?>

                <?php if (!empty($workLog['site_manager'])): ?>
                    <div class="role-item">
                        <div class="role-title">Site Manager / Safety Assistant</div>
                        <div class="role-name"><?= nl2br(esc($workLog['site_manager'])) ?></div>
                    </div>
                <?php endif; ?>

                <?php if (!empty($workLog['additional_roles'])): ?>
                    <div class="role-item">
                        <div class="role-title">Additional Roles</div>
                        <div class="role-name"><?= nl2br(esc($workLog['additional_roles'])) ?></div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <!-- ====== Section 3:  Contractors ====== -->
    <?php if (!empty($workers) && count($workers) > 0): ?>
        <div>
            <div class="section-title">
                <span class="section-number">3</span>
                Contractors
            </div>

            <table class="workers-table">
                <thead>
                    <tr>
                        <th style="width: 30px;">#</th>
                        <th>Contractor / Trade</th>
                        <th style="width: 80px;">Number of Workers</th>
                        <th>Work Location</th>
                        <th>Work Description</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($workers as $index => $worker): ?>
                        <tr>
                            <td><?= $index + 1 ?></td>
                            <td><?= esc($worker['contractor_name'] ?? '-') ?></td>
                            <td style="text-align: center;"><?= esc($worker['workers_count'] ?? '-') ?></td>
                            <td><?= esc($worker['work_location'] ?? '-') ?></td>
                            <td><?= nl2br(esc($worker['work_description'] ?? '-')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <!-- ====== Section 4: Equipment & Materials ====== -->
    <?php if (!empty($workLog['equipment_materials'])): ?>
        <div>
            <div class="section-title">
                <span class="section-number">4</span>
                Equipment &amp; Materials
            </div>

            <div class="equipment-section"><?= esc($workLog['equipment_materials']) ?></div>
        </div>
    <?php endif; ?>

    <!-- ====== Section 5: Notes ====== -->
    <?php if (!empty($notes) && count($notes) > 0): ?>
        <div>
            <div class="section-title">
                <span class="section-number">5</span>
                Notes
            </div>

            <table class="notes-table">
                <thead>
                    <tr>
                        <th style="width: 30px;">#</th>
                        <th style="width: 130px;">Note Type</th>
                        <th>Description</th>
                        <th style="width: 220px;">Image</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($notes as $index => $note): ?>
                        <tr>
                            <td><?= $index + 1 ?></td>
                            <td><?= esc($note['note_type'] ?? '-') ?></td>
                            <td><?= nl2br(esc($note['description'] ?? '-')) ?></td>
                            <td style="text-align: center;">
                                <?php if (!empty($note['image_base64'])): ?>
                                    <img src="<?= $note['image_base64'] ?>" class="note-image" alt="Image">
                                <?php else: ?>
                                    -
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <!-- ====== Signature ====== -->
    <?php if (!empty($workLog['author_name']) || !empty($signature) || !empty($supervisorSignature)): ?>
        <div class="signature-section">

            <?php if (!empty($workLog['author_name'])): ?>
                <div class="signature-block">
                    <div class="signature-label">Report Author</div>
                    <div class="signature-content">
                        <span style="font-weight:600; font-size:11pt;"><?= esc($workLog['author_name']) ?></span>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (!empty($signature)): ?>
                <div class="signature-block">
                    <div class="signature-label">Report Author Signature</div>
                    <div class="signature-content">
                        <img src="<?= $signature ?>" class="signature-image" alt="Signature">
                    </div>
                </div>
            <?php endif; ?>

            <?php if (!empty($supervisorSignature)): ?>
                <div class="signature-block">
                    <div class="signature-label">Supervisor Signature</div>
                    <div class="signature-content">
                        <img src="<?= $supervisorSignature ?>" class="signature-image" alt="Supervisor Signature">
                    </div>
                </div>
            <?php endif; ?>

        </div>
    <?php endif; ?>

</body>

</html>
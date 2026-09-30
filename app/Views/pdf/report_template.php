<?php $reportTheme = report_theme($organization ?? null); ?>
<!DOCTYPE html>
<html lang="en" dir="ltr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=1200">
    <title><?= esc($report['title'] ?? 'Inspection Report') ?></title>

    <!-- Google Fonts - Rubik -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Rubik:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">

    <!-- Material Design Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@mdi/font@7.4.47/css/materialdesignicons.min.css">

    <style>
        /* =========================================
           CSS Variables & Reset
           ========================================= */
        :root {
            --primary-color: <?= esc($reportTheme['primary']) ?>;
            --primary-dark: <?= esc($reportTheme['dark']) ?>;
            --secondary-color: #424242;
            --success-color: #4CAF50;
            --warning-color: #FF9800;
            --danger-color: #F44336;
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

        /* =========================================
           Typography & Base
           ========================================= */
        body {
            font-family: var(--font-family);
            font-size: 11pt;
            line-height: 1.6;
            color: var(--text-color);
            background: var(--bg-white);
            direction: ltr;
            margin: 0;
            padding: 0;
        }

        h1,
        h2,
        h3,
        h4,
        h5,
        h6 {
            font-weight: 600;
            line-height: 1.3;
            margin-bottom: 0.5em;
        }

        h1 {
            font-size: 24pt;
        }

        h2 {
            font-size: 18pt;
        }

        h3 {
            font-size: 14pt;
        }

        h4 {
            font-size: 12pt;
        }

        p {
            margin-bottom: 0.5em;
        }

        .structure-image-section {
            margin: 20px 0 24px;
            page-break-inside: avoid;
            break-inside: avoid;
        }

        .structure-image-title {
            font-size: 12pt;
            text-align: center;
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

        /* =========================================
           Page Layout
           ========================================= */
        @page {
            margin-top: 40mm;
            margin-bottom: 15mm;
            margin-left: 15mm;
            margin-right: 15mm;
        }

        .page {
            width: 100%;
            max-width: 210mm;
            margin: 0 auto;
            padding: 10mm;
            padding-top: 0;
            background: var(--bg-white);
        }

        .page-break {
            page-break-after: always;
        }

        /* =========================================
           Header Section
           ========================================= */

        .header-top {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 15px;
        }

        .company-logo {
            max-width: 150px;
            max-height: 60px;
        }

        .report-title {
            text-align: center;
            flex: 1;
        }

        .report-title h1 {
            color: var(--primary-color);
            margin-bottom: 5px;
        }

        .report-meta {
            font-size: 10pt;
            color: var(--text-secondary);
        }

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

        /* Wide item - spans two columns */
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

        /* =========================================
           Info Cards / Boxes
           ========================================= */
        .info-box {
            background: var(--bg-light);
            border: 1px solid var(--border-color);
            border-radius: 8px;
            padding: 15px;
            margin-top: 20px;
            page-break-inside: avoid;
            break-inside: avoid;
        }

        .info-box-title {
            font-size: 12pt;
            font-weight: 600;
            color: var(--primary-color);
            border-bottom: 1px solid var(--border-color);
            padding-bottom: 8px;
            margin-bottom: 10px;
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 10px;
        }

        .info-row {
            display: flex;
            gap: 8px;
            padding: 5px 0;
        }

        .info-label {
            font-weight: 500;
            color: var(--text-secondary);
            min-width: 100px;
        }

        .info-value {
            color: var(--text-color);
        }

        /* =========================================
           Table of Contents
           ========================================= */
        .toc {
            margin: 20px 0;
        }

        .toc-title {
            font-size: 16pt;
            color: var(--primary-color);
            margin-bottom: 15px;
            padding-bottom: 5px;
            border-bottom: 2px solid var(--primary-color);
        }

        .toc-list {
            list-style: none;
        }

        .toc-item {
            padding: 8px 0;
            border-bottom: 1px dashed var(--border-color);
            display: flex;
            justify-content: space-between;
        }

        .toc-number {
            font-weight: 600;
            color: var(--primary-color);
            margin-right: 10px;
        }

        .toc-name {
            flex: 1;
        }

        .toc-count {
            color: var(--text-secondary);
            font-size: 10pt;
        }

        /* =========================================
           Category Section
           ========================================= */
        .category-section {
            margin-bottom: 30px;
            page-break-inside: avoid;
            break-inside: avoid;
        }

        .category-header {
            background: var(--primary-color);
            color: white;
            padding: 0px 15px;
            /* border-radius: 8px 8px 0 0; */
            display: flex;
            align-items: center;
            gap: 10px;
            page-break-inside: avoid;
            break-inside: avoid;
            page-break-after: avoid;
            break-after: avoid;
        }

        .category-number {
            background: rgba(255, 255, 255, 0.2);
            padding: 3px 10px;
            border-radius: 4px;
            font-weight: 700;
        }

        .category-name {
            font-size: 14pt;
            font-weight: 600;
        }

        .category-icon {
            font-size: 20pt;
            margin-right: 8px;
            display: inline-flex;
            align-items: center;
            vertical-align: middle;
        }

        .category-icon.mdi::before {
            font-size: 24pt;
        }

        .category-content {
            /* border: 1px solid var(--border-color); */
            border-top: none;
            border-radius: 0 0 8px 8px;
            padding: 15px;
        }

        /* =========================================
           Issue Card
           ========================================= */
        .issue-card {
            background: #FFFFFF;
            /* border: 1px solid #D0D0D0; */
            border-radius: 4px;
            margin-bottom: 20px;
            overflow: hidden;
            page-break-inside: avoid;
            break-inside: avoid;
        }

        .issue-header {
            background: #F8F8F8;
            padding: 12px 15px;
            border-bottom: 1px solid #D0D0D0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .issue-number {
            background: #424242;
            color: white;
            padding: 3px 10px;
            border-radius: 4px;
            font-weight: 700;
            font-size: 11pt;
        }

        .issue-title {
            flex: 1;
            margin-left: 10px;
            font-weight: 600;
            font-size: 14pt;
        }

        .issue-location {
            padding: 2px 10px;
            margin-bottom: 5px;
            background: #F5F5F5;
            border-left: 3px solid #666666;
            border-radius: 4px;
            font-size: 14pt;
        }

        .location-title {
            font-weight: 600;
            color: #333333;
            display: inline;
            margin-right: 3px;
        }

        .location-text {
            color: var(--text-color);
            display: inline;
        }

        .issue-status {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 4px;
            font-size: 9pt;
            font-weight: 600;
            margin-left: 8px;
        }

        .issue-status.not-handled {
            background: #FFF3E0;
            color: #E65100;
            border: 1px solid #FFB74D;
        }

        .issue-status.not-relevant {
            background: #F5F5F5;
            color: #616161;
            border: 1px solid #BDBDBD;
        }

        .issue-status.handled {
            background: #E8F5E9;
            color: #1B5E20;
            border: 1px solid #81C784;
        }

        .issue-status.in-progress {
            background: #E3F2FD;
            color: #0D47A1;
            border: 1px solid #64B5F6;
        }

        .issue-status.completed {
            background: #E8F5E9;
            color: #1B5E20;
            border: 1px solid #81C784;
        }

        .issue-status.control-valid {
            background: #E8F5E9;
            color: #1B5E20;
            border: 1px solid #81C784;
        }

        .issue-status.control-invalid {
            background: #FFEBEE;
            color: #B71C1C;
            border: 1px solid #EF9A9A;
        }

        .issue-status.control-needs-improvement {
            background: #FFF3E0;
            color: #E65100;
            border: 1px solid #FFB74D;
        }

        .issue-status.control-not-relevant {
            background: #F5F5F5;
            color: #616161;
            border: 1px solid #BDBDBD;
        }

        .issue-body {
            padding: 15px;
        }

        .issue-section {
            margin-bottom: 30px;
        }

        .issue-section:last-child {
            margin-bottom: 0;
        }

        .issue-section-title {
            font-size: 14pt;
            font-weight: 600;
            color: var(--secondary-color);
            margin-bottom: 8px;
            padding-bottom: 5px;
            border-bottom: 1px solid var(--border-color);
        }

        /* =========================================
           Defects List
           ========================================= */
        .defects-list {
            list-style: none;
            page-break-inside: avoid;
            break-inside: avoid;
        }

        .defect-item {
            padding: 2px 10px;
            margin-bottom: 5px;
            background: #F5F5F5;
            border-left: 3px solid #666666;
            border-radius: 4px;
            font-size: 14pt;
        }

        .defect-number {
            font-weight: bold;
            color: #424242;
            margin-right: 8px;
        }

        .defect-text {
            color: var(--text-color);
        }

        /* =========================================
           Standards List
           ========================================= */
        .standards-list {
            list-style: none;
            page-break-inside: avoid;
            break-inside: avoid;
        }

        .standard-item {
            padding: 8px 10px;
            margin-bottom: 5px;
            background: #E3F2FD;
            border-left: 3px solid var(--primary-color);
            border-radius: 4px;
            display: flex;
            gap: 10px;
            align-items: flex-start;
        }

        .standard-image {
            width: 100%;
            object-fit: contain;
            border-radius: 4px;
            background: white;
        }

        .standard-content {
            flex: 1;
        }

        .standard-name {
            font-weight: 500;
        }

        .standard-category {
            font-size: 9pt;
            color: var(--text-secondary);
        }

        /* =========================================
           Images Grid
           ========================================= */
        .images-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 10px;
        }

        .image-item {
            display: flex;
            flex-direction: column;
            page-break-inside: avoid;
            break-inside: avoid;
            position: relative;
        }

        .image-item img {
            width: 100%;
            object-fit: cover;
            aspect-ratio: 4 / 3;
        }

        .image-caption {
            font-size: 15px;
            color: #ffffff;
            text-align: center;
            padding: 4px 0;
            background: #101010ad;
            position: absolute;
            width: 100%;
        }

        .illustration-image {
            margin-bottom: 10px;
        }

        .illustration-image img {
            max-width: 100%;
            max-height: 200px;
            border-radius: 4px;
            border: 1px solid var(--border-color);
        }

        /* =========================================
           Recommendation Box
           ========================================= */
        .recommendation-box {
            padding: 2px 10px;
            margin-bottom: 5px;
            background: #F5F5F5;
            border-left: 3px solid #666666;
            border-radius: 4px;
            font-size: 14pt;
        }

        .recommendation-title {
            font-weight: 600;
            color: #333333;
            display: inline;
            margin-right: 3px;
        }

        .recommendation-text {
            color: var(--text-color);
            display: inline;
        }

        /* =========================================
           Cost Section
           ========================================= */
        .cost-section {
            background: #FAFAFA;
            border: 1px solid #CCCCCC;
            padding: 0 15px;
            border-radius: 4px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 4px;
            font-size: 14pt;
            page-break-inside: avoid;
            break-inside: avoid;
        }

        .cost-label {
            font-weight: 500;
            color: #555555;
        }

        .cost-value {
            font-weight: 700;
            font-size: 13pt;
            color: #212121;
        }

        /* =========================================
           Summary Section
           ========================================= */
        .summary-section {
            margin-top: 30px;
            /* border-top: 2px solid var(--primary-color); */
            page-break-before: always;
            break-before: page;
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

        /* =========================================
           Cost Estimate Table
           ========================================= */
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

        .total-cost-card {
            background: linear-gradient(135deg, var(--primary-color), var(--primary-dark));
            color: white;
        }

        .total-cost-card .summary-card-value,
        .total-cost-card .summary-card-label {
            color: white;
        }


        /* =========================================
           Signature Section
           ========================================= */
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

        /* =========================================
           Footer
           ========================================= */
        .report-footer {
            margin-top: 40px;
            padding-top: 15px;
            border-top: 1px solid var(--border-color);
            text-align: center;
            font-size: 9pt;
            color: var(--text-secondary);
        }

        /* =========================================
           Print Styles
           ========================================= */
        @media print {
            body {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }

            .page {
                padding: 0;
            }

            .page-break {
                page-break-after: always;
            }

            .issue-card {
                page-break-inside: avoid;
            }

            /* Prevent orphan lines */
            p,
            li,
            .defect-item,
            .standard-item {
                orphans: 3;
                widows: 3;
            }
        }

        /* =========================================
           Notes Section
           ========================================= */
        .notes-section {
            margin-top: 20px;
            padding: 15px;
            background: #ECEFF1;
            border: 1px solid #CFD8DC;
            border-radius: 8px;
            page-break-inside: avoid;
            break-inside: avoid;
        }

        .notes-title {
            font-size: 12pt;
            font-weight: 600;
            color: var(--secondary-color);
            margin-bottom: 10px;
        }

        .notes-content {
            white-space: pre-line;
            line-height: 1.4;
        }

        /* =========================================
           Documents Reviewed Section
           ========================================= */
        /* .documents-section {
            margin-top: 20px;
        } */

        .documents-list {
            list-style: disc;
            padding-left: 20px;
        }

        .documents-list li {
            margin-bottom: 5px;
        }
    </style>
</head>

<body>
    <div class="page">
        <!-- ======================================
             Header Section
             ====================================== -->
        <header class="report-header">
            <div class="header-top">

                <div class="report-title">
                    <h1><?= esc($report['title'] ?? 'Inspection Report') ?></h1>
                    <div class="report-meta">
                        <?php if (!empty($report['file_name'])): ?>
                            <span>File Name: <?= esc($report['file_name']) ?></span>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- <div class="report-date">
                    <?= $reportDate ?>
                </div> -->
            </div>

            <!-- Main report details -->
            <div class="header-info">
                <?php if (!empty($report['client_name'])): ?>
                    <div class="header-info-item">
                        <span class="header-info-label">Client:</span>
                        <span class="header-info-value"><?= esc($report['client_name']) ?></span>
                    </div>
                <?php endif; ?>

                <?php if (!empty($report['claim_number'])): ?>
                    <div class="header-info-item">
                        <span class="header-info-label">Claim Number:</span>
                        <span class="header-info-value"><?= esc($report['claim_number']) ?></span>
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
        </header>


        <!-- ======================================
             Testimony
             ====================================== -->
        <?php if (!empty($report['include_testimony']) && !empty($report['testimony_text'])): ?>
            <div class="info-box">
                <div class="info-box-title">Testimony</div>
                <div class="testimony-text"><?= nl2br(esc($report['testimony_text'])) ?></div>
            </div>
        <?php endif; ?>



        <!-- ======================================
             Structure Description
             ====================================== -->
        <?php if (!empty($report['structure_description'])): ?>
            <div class="info-box">
                <div class="info-box-title">Structure Description</div>
                <p><?= nl2br(esc($report['structure_description'])) ?></p>
            </div>
        <?php endif; ?>

        <!-- ======================================
             Structure Image
             ====================================== -->
        <?php if (!empty($report['structure_image'])): ?>
            <div class="structure-image-section">
                <div class="structure-image-title">Structure Image</div>
                <img class="structure-image" src="<?= esc($report['structure_image_pdf_src'] ?? $report['structure_image']) ?>" alt="Structure Image" />
            </div>
        <?php endif; ?>

        <!-- ======================================
             Documents Reviewed
             ====================================== -->
        <?php if (!empty($report['documents_reviewed'])): ?>
            <div class="info-box documents-section">
                <div class="info-box-title">Documents Reviewed</div>
                <p><?= nl2br(esc($report['documents_reviewed'])) ?></p>
            </div>
        <?php endif; ?>

        <!-- ======================================
             Report Settings - Background Info (Page 2+)
             Report settings - background information (page two onwards)
             ====================================== -->
        <?php
        // Check whether the inspector details from the settings should be shown
        $shouldShowInspectorDetails = !empty($report['show_inspector_details']) && !empty($reportSettings);

        if ($shouldShowInspectorDetails) {
            $hasReportSettings = (
                !empty($reportSettings['education']) ||
                !empty($reportSettings['experience']) ||
                !empty($reportSettings['professional_tools']) ||
                !empty($reportSettings['inspection_principles']) ||
                !empty($reportSettings['additional_notes'])
            );
        } else {
            $hasReportSettings = false;
        }

        // Check whether there are visible issues (not handled) - to avoid empty pages
        $showHandledIssues = !empty($reportSettings['show_handled_issues']);
        $hasVisibleIssues = false;
        foreach ($issues as $_issue) {
            if ($showHandledIssues || !in_array($_issue['status'] ?? '', ['handled', 'completed'])) {
                $hasVisibleIssues = true;
                break;
            }
        }
        ?>
        <?php if ($hasReportSettings || $hasVisibleIssues): ?>
            <div class="page-break"></div>
        <?php endif; ?>
        <?php if ($hasReportSettings): ?>
            <!-- Education details -->
            <?php if (!empty($reportSettings['education'])): ?>
                <div class="info-box">
                    <div class="info-box-title">Education Details</div>
                    <p><?= nl2br(esc($reportSettings['education'])) ?></p>
                </div>
            <?php endif; ?>

            <!-- Relevant experience -->
            <?php if (!empty($reportSettings['experience'])): ?>
                <div class="info-box">
                    <div class="info-box-title">Relevant Experience</div>
                    <p><?= nl2br(esc($reportSettings['experience'])) ?></p>
                </div>
            <?php endif; ?>

            <!-- Professional tools -->
            <?php if (!empty($reportSettings['professional_tools'])): ?>
                <div class="info-box">
                    <div class="info-box-title">Professional Tools Used During Inspection</div>
                    <p><?= nl2br(esc($reportSettings['professional_tools'])) ?></p>
                </div>
            <?php endif; ?>

            <!-- Inspection principles -->
            <?php if (!empty($reportSettings['inspection_principles'])): ?>
                <div class="info-box">
                    <div class="info-box-title">Inspection Principles</div>
                    <p><?= nl2br(esc($reportSettings['inspection_principles'])) ?></p>
                </div>
            <?php endif; ?>

            <!-- Additional notes -->
            <?php if (!empty($reportSettings['additional_notes'])): ?>
                <div class="info-box">
                    <div class="info-box-title">Additional Notes</div>
                    <p><?= nl2br(esc($reportSettings['additional_notes'])) ?></p>
                </div>
            <?php endif; ?>

            <div class="page-break"></div>
        <?php endif; ?>

        <!-- ======================================
             Table of Contents
             ====================================== -->
        <?php if (!empty($categories)): ?>
            <?php
            // Filter handled issues out of the table of contents
            $visibleIssues = array_filter($issues, function ($issue) use ($showHandledIssues) {
                return $showHandledIssues || !in_array($issue['status'] ?? '', ['handled', 'completed']);
            });
            // Sequential numbering only for categories that have defects
            $categoryDisplayNumbers = [];
            $currentNumber = 1;
            foreach ($categories as $category) {
                $categoryIssueCount = 0;
                foreach ($visibleIssues as $issue) {
                    if (($issue['category_id'] ?? 0) == $category['id']) {
                        $categoryIssueCount++;
                    }
                }
                if ($categoryIssueCount > 0) {
                    $categoryDisplayNumbers[$category['id']] = $currentNumber;
                    $currentNumber++;
                }
            }
            ?>
            <?php if (empty($reportSettings['hide_toc'])): ?>
                <div class="toc">
                    <h2 class="toc-title">Table of Contents</h2>
                    <ul class="toc-list">
                        <?php foreach ($categories as $category): ?>
                            <?php
                            // Count issues in the category (excluding handled ones)
                            $categoryIssueCount = 0;
                            foreach ($visibleIssues as $issue) {
                                if (($issue['category_id'] ?? 0) == $category['id']) {
                                    $categoryIssueCount++;
                                }
                            }
                            // Skip categories without issues
                            if ($categoryIssueCount === 0) {
                                continue;
                            }
                            $displayNumber = $categoryDisplayNumbers[$category['id']] ?? '';
                            ?>
                            <li class="toc-item">
                                <span class="toc-number"><?= $displayNumber ?></span>
                                <span class="toc-name"><?= esc($category['name']) ?></span>
                                <span class="toc-count">(<?= $categoryIssueCount ?> issues)</span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <?php if (empty($reportSettings['hide_toc']) && !empty($categoryDisplayNumbers)): ?>
            <div class="page-break"></div>
        <?php endif; ?>

        <!-- ======================================
             Issues by Category
             ====================================== -->
        <?php
        // Group issues by category (excluding handled issues, unless the setting is enabled)
        $issuesByCategory = [];
        foreach ($issues as $issue) {
            if (!$showHandledIssues && in_array($issue['status'] ?? '', ['handled', 'completed'])) {
                continue;
            }
            $catId = $issue['category_id'] ?? 0;
            if (!isset($issuesByCategory[$catId])) {
                $issuesByCategory[$catId] = [];
            }
            $issuesByCategory[$catId][] = $issue;
        }
        ?>

        <?php foreach ($categories as $category): ?>
            <?php $categoryIssues = $issuesByCategory[$category['id']] ?? []; ?>
            <?php if (!empty($categoryIssues)): ?>
                <?php $displayNumber = $categoryDisplayNumbers[$category['id']] ?? $category['display_number']; ?>
                <section class="category-section">
                    <div class="category-header">
                        <?php if (!empty($category['icon'])): ?>
                            <?php if (str_starts_with($category['icon'], 'mdi-')): ?>
                                <i class="mdi <?= esc($category['icon']) ?> category-icon"></i>
                            <?php else: ?>
                                <span class="category-icon"><?= $category['icon'] ?></span>
                            <?php endif; ?>
                        <?php endif; ?>
                        <span class="category-number"><?= $displayNumber ?></span>
                        <span class="category-name"><?= esc($category['name']) ?></span>
                    </div>
                    <div class="category-content">
                        <?php $issueCounter = 1;
                        foreach ($categoryIssues as $issue): ?>
                            <?php $issueNewDisplayNum = $displayNumber . '.' . $issueCounter;
                            $issueCounter++; ?>
                            <article class="issue-card">
                                <div class="issue-header">
                                    <span class="issue-number"><?= $issueNewDisplayNum ?></span>
                                    <span class="issue-title">Issue: <?= esc($issue['name']) ?></span>
                                    <div style="display: flex; align-items: center; gap: 8px;">
                                        <?php if (!empty($issue['status']) && $issue['status'] !== 'not-display'): ?>
                                            <?php
                                            $statusLabels = [
                                                'not-handled' => 'Not Handled',
                                                'not-relevant' => 'Not Relevant',
                                                'handled' => 'Handled',
                                                'partially-handled' => 'Partially Handled',
                                                'in-progress' => 'In Progress',
                                                'completed' => 'Handled'
                                            ];
                                            $statusClass = $issue['status'] ?? 'not-handled';
                                            $statusLabel = $statusLabels[$statusClass] ?? $issue['status'];
                                            ?>
                                            <span class="issue-status <?= $statusClass ?>"><?= $statusLabel ?></span>
                                        <?php endif; ?>

                                        <?php if (!empty($issue['control_status']) && $issue['control_status'] !== 'not-display'): ?>
                                            <?php
                                            $controlStatusLabels = [
                                                'valid' => 'Valid',
                                                'invalid' => 'Invalid',
                                                'needs-improvement' => 'Needs Improvement',
                                                'not-relevant' => 'Not Relevant',
                                            ];
                                            $controlStatusLabel = $controlStatusLabels[$issue['control_status']] ?? $issue['control_status'];
                                            ?>
                                            <span class="issue-status control-<?= esc($issue['control_status']) ?>">Control: <?= esc($controlStatusLabel) ?></span>
                                        <?php endif; ?>

                                    </div>
                                </div>

                                <div class="issue-body">
                                    <!-- Defects -->
                                    <?php if (!empty($issue['defects'])): ?>
                                        <div class="issue-section">
                                            <ul class="defects-list">
                                                <?php $defectCounter = 1;
                                                foreach ($issue['defects'] as $defect): ?>
                                                    <li class="defect-item">
                                                        <span class="defect-number"><?= $issueNewDisplayNum . '.' . $defectCounter ?></span>
                                                        <span class="defect-text"><?= esc($defect['description']) ?></span>
                                                    </li>
                                                <?php $defectCounter++;
                                                endforeach; ?>
                                            </ul>
                                            <?php if (!empty($issue['location'])): ?>
                                                <div class="issue-location">
                                                    <span class="location-title">Location:</span><span class="location-text"> <?= esc($issue['location']) ?></span>
                                                </div>
                                            <?php endif; ?>

                                            <!-- Recommendation -->
                                            <?php if (!empty($issue['recommendation'])): ?>
                                                <div class="recommendation-box">
                                                    <span class="recommendation-title">Recommendation:</span> <span class="recommendation-text"><?= nl2br(esc($issue['recommendation'])) ?></span>
                                                </div>
                                            <?php endif; ?>

                                            <!-- Cost -->
                                            <?php if (!empty($issue['has_cost']) && !empty($issue['price_per_unit'])): ?>
                                                <div class="cost-section">
                                                    <div class="cost-details">
                                                        <span class="cost-label">Estimated Cost:</span>
                                                        <?php if (!empty($issue['quantity']) && $issue['quantity'] > 1): ?>
                                                            <span class="cost-breakdown">
                                                                <?= number_format($issue['price_per_unit'], 2) ?> ₪ × <?= $issue['quantity'] ?> <?= $issue['unit'] ?? 'units' ?>
                                                            </span>
                                                        <?php endif; ?>
                                                    </div>
                                                    <span class="cost-value">
                                                        <?= number_format($issue['price_per_unit'] * ($issue['quantity'] ?? 1), 2) ?> ₪
                                                    </span>
                                                </div>
                                            <?php endif; ?>


                                        </div>
                                    <?php endif; ?>


                                    <!-- Images -->
                                    <?php if (!empty($issue['images'])): ?>
                                        <!-- <div class="page-break"></div> -->
                                        <div class="issue-section">
                                            <h4 class="issue-section-title">Images:</h4>
                                            <div class="images-grid">
                                                <?php foreach ($issue['images'] as $image): ?>
                                                    <div class="image-item">
                                                        <img src="<?= esc($image['pdf_src'] ?? ($baseUrl . $image['image_path'] . '?t=' . (isset($image['updated_at']) ? strtotime($image['updated_at']) : time()))) ?>" alt="Image" onerror="this.style.display='none'">
                                                        <?php if (!empty($image['caption'])): ?>
                                                            <div class="image-caption"><?= esc($image['caption']) ?></div>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    <?php endif; ?>


                                    <!-- Standards -->
                                    <?php if (!empty($issue['standards'])): ?>
                                        <div class="issue-section">
                                            <h4 class="issue-section-title">Standards and Professional Rules:</h4>
                                            <ul class="standards-list">
                                                <?php foreach ($issue['standards'] as $standard): ?>
                                                    <li class="standard-item">
                                                        <?php if (!empty($standard['standard_image'])): ?>
                                                            <img src="<?= esc($standard['pdf_src'] ?? ($baseUrl . $standard['standard_image'] . '?t=' . (isset($standard['updated_at']) ? strtotime($standard['updated_at']) : time()))) ?>" alt="" class="standard-image" onerror="this.style.display='none'">
                                                        <?php endif; ?>
                                                        <div class="standard-content">
                                                            <?php if (!empty($standard['category_name'])): ?>
                                                                <div class="standard-category"><?= esc($standard['category_name']) ?></div>
                                                            <?php endif; ?>
                                                        </div>
                                                    </li>
                                                <?php endforeach; ?>
                                            </ul>
                                        </div>
                                    <?php endif; ?>

                                    <!-- Custom standard -->
                                    <?php if (!empty($issue['custom_standard'])): ?>
                                        <div class="issue-section">
                                            <h4 class="issue-section-title">Standards and Professional Rules</h4>
                                            <p><?= nl2br(esc($issue['custom_standard'])) ?></p>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>
        <?php endforeach; ?>


        <!-- ======================================
             Summary Section
             ====================================== -->
        <section class="summary-section">
            <h2 class="summary-title">Report Summary</h2>

            <?php if ($totals['total_cost'] > 0): ?>
                <?php
                // Check whether there are visible issues with a cost (after filtering handled ones)
                $hasVisibleCostIssues = false;
                foreach ($issues as $_ci) {
                    if (!$showHandledIssues && in_array($_ci['status'] ?? '', ['handled', 'completed'])) continue;
                    if (!empty($_ci['has_cost']) && !empty($_ci['price_per_unit'])) {
                        $hasVisibleCostIssues = true;
                        break;
                    }
                }
                ?>
                <?php if ($hasVisibleCostIssues): ?>
                    <h3 style="font-size: 18pt; color: var(--secondary-color); margin-bottom: 20px; text-align: center; font-weight: 500;">Cost Estimate</h3>
                    <?php
                    // Use the percentages from the report settings
                    $subtotal = $totals['total_cost'];
                    $supervisionPercent = $totals['supervision_percent'] ?? 10;
                    $vatPercent = $totals['vat_percent'] ?? 18;
                    $batzamPercent = $totals['batzam_percent'] ?? 0;
                    $afterSupervision = $totals['after_supervision'] ?? ($subtotal * (1 + $supervisionPercent / 100));
                    $afterBatzam = $totals['after_batzam'] ?? ($afterSupervision * (1 + $batzamPercent / 100));
                    $finalTotal = $totals['final_total'] ?? ($afterBatzam * (1 + $vatPercent / 100));
                    ?>
                    <table class="cost-estimate-table">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Subject</th>
                                <th>Defect</th>
                                <th>Quantity</th>
                                <th>Unit</th>
                                <th>Price Per Unit</th>
                                <th>Total Price</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($issues as $issue): ?>
                                <?php if (!$showHandledIssues && in_array($issue['status'] ?? '', ['handled', 'completed'])) continue; ?>
                                <?php if (!empty($issue['has_cost']) && !empty($issue['price_per_unit'])): ?>
                                    <?php
                                    $defectDescription = '';
                                    if (!empty($issue['defects'][0]['description'])) {
                                        $defectDescription = $issue['defects'][0]['description'];
                                    } elseif (!empty($issue['name'])) {
                                        $defectDescription = $issue['name'];
                                    }

                                    $defectDescription = trim($defectDescription ?? '');
                                    $defectWords = $defectDescription !== '' ? preg_split('/\s+/u', $defectDescription) : [];
                                    $defectPreview = $defectDescription !== '' ? implode(' ', array_slice($defectWords, 0, 15)) : '';
                                    if (count($defectWords) > 15) {
                                        $defectPreview .= '...';
                                    }
                                    // Find the category name
                                    $categoryName = '';
                                    foreach ($categories as $cat) {
                                        if ($cat['id'] == ($issue['category_id'] ?? 0)) {
                                            $categoryName = $cat['name'];
                                            break;
                                        }
                                    }
                                    // Use a display_number corrected to the right category numbers after filtering
                                    $catCorrectedNum = $categoryDisplayNumbers[$issue['category_id']] ?? ($issue['category_number'] ?? null);
                                    $issueDisplayNumber = $catCorrectedNum !== null ? $catCorrectedNum . '.' . $issue['issue_number'] : $issue['display_number'];
                                    ?>
                                    <tr>
                                        <td><?= esc($issueDisplayNumber) ?></td>
                                        <td><?= esc($categoryName) ?></td>
                                        <td><?= esc($defectPreview !== '' ? $defectPreview : $issueDisplayNumber) ?></td>
                                        <td><?= $issue['quantity'] ?? 1 ?></td>
                                        <td><?= esc($issue['unit'] ?? 'Unit') ?></td>
                                        <td><?= number_format($issue['price_per_unit'], 2) ?>₪</td>
                                        <td><?= number_format($issue['price_per_unit'] * ($issue['quantity'] ?? 1), 2) ?>₪</td>
                                    </tr>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr class="total-row">
                                <td colspan="6" style="text-align: left;">Total Cost</td>
                                <td><?= number_format($subtotal, 2) ?>₪</td>
                            </tr>
                            <?php if ($supervisionPercent > 0): ?>
                                <tr class="supervision-row">
                                    <td colspan="6" style="text-align: left;">Total costs after supervision (<?= $supervisionPercent ?>%)</td>
                                    <td><?= number_format($afterSupervision, 2) ?>₪</td>
                                </tr>
                            <?php endif; ?>
                            <?php if ($batzamPercent > 0): ?>
                                <tr class="supervision-row">
                                    <td colspan="6" style="text-align: left;">Total costs after Batz"am (<?= $batzamPercent ?>%)</td>
                                    <td><?= number_format($afterBatzam, 2) ?>₪</td>
                                </tr>
                            <?php endif; ?>
                            <tr class="vat-row">
                                <td colspan="6" style="text-align: left;">Total costs including VAT (<?= $vatPercent ?>%)</td>
                                <td><?= number_format($finalTotal, 2) ?>₪</td>
                            </tr>
                        </tfoot>
                    </table>
                <?php endif; ?>
            <?php endif; // hasVisibleCostIssues 
            ?>

            <?php
            $nonEmptyCategoryCount = isset($categoryDisplayNumbers) && is_array($categoryDisplayNumbers)
                ? count($categoryDisplayNumbers)
                : 0;
            ?>
            <?php if (empty($reportSettings['hide_summary_boxes'])): ?>
                <div class="summary-grid">
                    <div class="summary-card">
                        <div class="summary-card-value"><?= $nonEmptyCategoryCount ?></div>
                        <div class="summary-card-label">Categories</div>
                    </div>

                    <div class="summary-card">
                        <div class="summary-card-value"><?= $totals['issue_count'] ?></div>
                        <div class="summary-card-label">Issues</div>
                    </div>

                    <div class="summary-card">
                        <div class="summary-card-value"><?= $totals['defect_count'] ?></div>
                        <div class="summary-card-label">Defects</div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- <?php if ($totals['total_cost'] > 0): ?>
                <div class="summary-grid" style="margin-top: 13px;">
                    <div class="summary-card total-cost-card" style="grid-column: span 3;">
                        <div class="summary-card-value"><?= $totals['formatted_cost'] ?></div>
                        <div class="summary-card-label">Total Estimated Repair Cost</div>
                    </div>
                </div>
            <?php endif; ?> -->
        </section>

        <!-- ======================================
             Notes Section
             ====================================== -->
        <?php if (!empty($report['notes'])): ?>
            <section class="notes-section">
                <h3 class="notes-title">Additional Notes</h3>
                <div class="notes-content"><?= esc($report['notes']) ?></div>
            </section>
        <?php endif; ?>

        <!-- ======================================
             Conclusions Section
             ====================================== -->
        <?php if (!empty($report['conclusions'])): ?>
            <section class="notes-section">
                <h3 class="notes-title">Conclusions</h3>
                <div class="notes-content"><?= esc($report['conclusions']) ?></div>
            </section>
        <?php endif; ?>

        <!-- ======================================
             Signature Section
             ====================================== -->
        <section class="signature-section">
            <!-- Report editor signature (from the report settings) - above the client signature -->
            <div class="signature-box">
                <div class="signature-line">
                    <?php if (!empty($reportSettings['signature'])): ?>
                        <img src="<?= esc($reportSettings['signature_pdf_src'] ?? $reportSettings['signature']) ?>" alt="Report Editor Signature" class="signature-image" onerror="this.style.display='none'">
                    <?php endif; ?>
                </div>
                <div class="signature-label">Report Editor Signature</div>
            </div>

            <!-- Client signature -->
            <?php if (!empty($report['client_signature'])): ?>
                <div class="signature-box">
                    <div class="signature-line">

                        <img src="<?= esc($report['client_signature_pdf_src'] ?? $report['client_signature']) ?>" alt="Client Signature" class="signature-image" onerror="this.style.display='none'">

                    </div>
                    <div class="signature-label">Client Signature</div>
                </div>
            <?php endif; ?>
        </section>

        <!-- Footer is added automatically at the bottom of every page by Browsershot -->
    </div>
</body>

</html>
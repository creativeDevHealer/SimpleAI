<!DOCTYPE html>
<html lang="he" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>בדיקת PDF - מערכת דוחות</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #b8dc25 0%, #2ab252 100%);
            min-height: 100vh;
            padding: 20px 15px;
            direction: rtl;
        }

        .container {
            background: white;
            border-radius: 15px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            padding: 20px;
            max-width: 1200px;
            margin: 0 auto;
        }

        h1 {
            color: #333;
            margin-bottom: 5px;
            font-size: 24px;
            text-align: center;
        }

        .subtitle {
            color: #666;
            text-align: center;
            margin-bottom: 15px;
            font-size: 13px;
        }

        .table-wrapper {
            overflow-x: auto;
            margin-bottom: 15px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            background: white;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }

        thead {
            background: linear-gradient(135deg, #b8dc25 0%, #2ab252 100%);
            color: white;
        }

        th {
            padding: 8px 8px;
            text-align: right;
            font-weight: 600;
            font-size: 13px;
            border-bottom: 2px solid rgba(255, 255, 255, 0.1);
        }

        tbody tr {
            border-bottom: 1px solid #e0e0e0;
            transition: background-color 0.2s ease;
        }

        tbody tr:hover {
            background-color: #f8f9fa;
        }

        tbody tr:last-child {
            border-bottom: none;
        }

        td {
            padding: 6px 8px;
            font-size: 13px;
            color: #333;
            vertical-align: middle;
        }

        .report-id {
            background: #2ab252;
            color: white;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 600;
            display: inline-block;
        }

        .report-title {
            font-weight: 600;
            color: #333;
        }

        .buttons {
            display: flex;
            gap: 4px;
            flex-wrap: nowrap;
            justify-content: center;
        }

        .btn {
            padding: 4px 10px;
            border: none;
            border-radius: 4px;
            font-size: 11px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            text-align: center;
            transition: all 0.2s ease;
            display: inline-block;
            white-space: nowrap;
        }

        .btn-download {
            background: linear-gradient(135deg, #b8dc25 0%, #2ab252 100%);
            color: white;
        }

        .btn-download:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(42, 178, 82, 0.4);
        }

        .btn-preview {
            background: #2196F3;
            color: white;
        }

        .btn-preview:hover {
            background: #1976D2;
            transform: translateY(-2px);
        }

        .btn-header {
            background: #FFC107;
            color: #333;
        }

        .btn-header:hover {
            background: #FFB300;
            transform: translateY(-2px);
        }

        .btn-worklog {
            background: linear-gradient(135deg, #ff8c00, #e65100);
            color: white;
        }

        .btn-worklog:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(230, 81, 0, 0.4);
        }

        .info-box {
            background: #e3f2fd;
            border-right: 3px solid #2196F3;
            padding: 10px;
            border-radius: 6px;
            margin-top: 15px;
        }

        .info-box h3 {
            color: #1976D2;
            margin-bottom: 5px;
            font-size: 13px;
        }

        .info-box p {
            color: #555;
            font-size: 11px;
            line-height: 1.4;
            margin: 3px 0;
        }

        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: #999;
        }

        .empty-state-icon {
            font-size: 64px;
            margin-bottom: 16px;
        }

        @media (max-width: 768px) {
            .container {
                padding: 15px;
            }

            h1 {
                font-size: 18px;
            }

            th,
            td {
                padding: 5px 4px;
                font-size: 10px;
            }

            .btn {
                padding: 3px 6px;
                font-size: 9px;
            }

            .report-id {
                font-size: 9px;
                padding: 2px 6px;
            }
        }
    </style>
</head>

<body>
    <div class="container">
        <h1>🔍 מערכת בדיקת PDF</h1>
        <p class="subtitle">טבלת דוחות להורדה ותצוגה מקדימה</p>

        <!-- דוחות רגילים -->
        <?php if (!empty($reports)): ?>
            <h2 style="margin-top: 20px; margin-bottom: 10px; color: #333; font-size: 18px;">📊 דוחות רגילים</h2>
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th style="width: 60px;">מס'</th>
                            <th>כותרת</th>
                            <th style="width: 140px;">לקוח</th>
                            <th style="width: 80px;">תאריך</th>
                            <th style="width: 200px; text-align: center;">פעולות</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($reports as $report): ?>
                            <tr>
                                <td><span class="report-id">#<?= esc($report['file_name']) ?></span></td>
                                <td class="report-title"><?= esc($report['title']) ?></td>
                                <td><?= esc($report['client_name'] ?? 'לא צוין') ?></td>
                                <td><?= !empty($report['visit_date']) ? date('d/m/Y', strtotime($report['visit_date'])) : '-' ?></td>
                                <td>
                                    <div class="buttons">
                                        <a href="<?= base_url('pdf/generate/' . $report['uuid'] . '?token=' . urlencode($token ?? '')) ?>" class="btn btn-download">📥 הורד</a>
                                        <a href="<?= base_url('pdf/preview/' . $report['uuid'] . '?token=' . urlencode($token ?? '')) ?>" class="btn btn-preview" target="_blank">👁️ תצוגה</a>
                                        <a href="<?= base_url('pdf/header/' . $report['uuid'] . '?token=' . urlencode($token ?? '')) ?>" class="btn btn-header" target="_blank">📋 הדר</a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <div class="empty-state-icon">📭</div>
                <p>אין דוחות רגילים זמינים במערכת</p>
            </div>
        <?php endif; ?>

        <!-- דוחות תגובה -->
        <?php if (!empty($responseReports)): ?>
            <h2 style="margin-top: 30px; margin-bottom: 10px; color: #333; font-size: 18px;">📝 דוחות תגובה</h2>
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th style="width: 100px;">UUID</th>
                            <th>כותרת</th>
                            <th style="width: 100px;">מספר טענות</th>
                            <th style="width: 80px;">תאריך</th>
                            <th style="width: 200px; text-align: center;">פעולות</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($responseReports as $report): ?>
                            <tr>
                                <td><span class="report-id"><?= esc(substr($report['uuid'], 0, 8)) ?>...</span></td>
                                <td class="report-title"><?= esc($report['title']) ?></td>
                                <td style="text-align: center;"><?= esc($report['claims_count'] ?? 0) ?></td>
                                <td><?= !empty($report['created_at']) ? date('d/m/Y', strtotime($report['created_at'])) : '-' ?></td>
                                <td>
                                    <div class="buttons">
                                        <a href="<?= base_url('response-reports/view/' . $report['uuid']) ?>" class="btn btn-download" target="_blank">📥 PDF</a>
                                        <a href="<?= base_url('response-reports/preview/' . $report['uuid'] . '?token=' . urlencode($token ?? '')) ?>" class="btn btn-preview" target="_blank">👁️ תצוגה</a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <!-- יומני עבודה -->
        <?php if (!empty($workLogs)): ?>
            <h2 style="margin-top: 30px; margin-bottom: 10px; color: #333; font-size: 18px;">🗂️ יומני עבודה</h2>
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th style="width: 100px;">UUID</th>
                            <th>שם פרויקט</th>
                            <th style="width: 90px;">תאריך</th>
                            <th style="width: 80px;">סטטוס</th>
                            <th style="width: 170px; text-align: center;">פעולות</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($workLogs as $wl): ?>
                            <tr>
                                <td><span class="report-id"><?= esc(substr($wl['uuid'], 0, 8)) ?>...</span></td>
                                <td class="report-title"><?= esc($wl['project_name'] ?? $wl['file_name'] ?? 'ללא שם') ?></td>
                                <td><?= !empty($wl['log_date']) ? date('d/m/Y', strtotime($wl['log_date'])) : '-' ?></td>
                                <td><?= esc($wl['status'] === 'completed' ? '✅ הופק' : '📝 טיוטה') ?></td>
                                <td>
                                    <div class="buttons">
                                        <a href="<?= base_url('pdf/worklog/generate/' . $wl['uuid'] . '?token=' . urlencode($token ?? '')) ?>" class="btn btn-worklog">📥 הורד PDF</a>
                                        <a href="<?= base_url('pdf/worklog/preview/' . $wl['uuid'] . '?token=' . urlencode($token ?? '')) ?>" class="btn btn-preview" target="_blank">👁️ תצוגה</a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php elseif (isset($workLogs)): ?>
            <h2 style="margin-top: 30px; margin-bottom: 10px; color: #333; font-size: 18px;">🗂️ יומני עבודה</h2>
            <div class="empty-state">
                <div class="empty-state-icon">📋</div>
                <p>אין יומני עבודה זמינים במערכת</p>
            </div>
        <?php endif; ?>

        <div class="info-box">
            <h3>💡 מידע שימושי</h3>
            <p><strong>דוחות רגילים:</strong></p>
            <p>• <strong>הורד PDF:</strong> מוריד את הדוח כקובץ PDF מוכן להדפסה</p>
            <p>• <strong>תצוגה מקדימה:</strong> פותח את הדוח בדפדפן (HTML)</p>
            <p>• <strong>צפה בהדר:</strong> מציג את ההדר שמופיע בכל עמוד</p>
            <p style="margin-top: 10px;"><strong>דוחות תגובה:</strong></p>
            <p>• <strong>PDF:</strong> פותח את ה-PDF השמור בדפדפן (inline)</p>
            <p>• <strong>תצוגה מקדימה:</strong> פותח את דוח התגובה בדפדפן (HTML)</p>
            <p style="margin-top: 10px;"><strong>יומני עבודה:</strong></p>
            <p>• <strong>הורד PDF:</strong> יוצר ומוריד PDF מהתבנית (ללא שמירה, ללא מכסה)</p>
            <p>• <strong>תצוגה מקדימה:</strong> פותח את תבנית ה-HTML של יומן העבודה בדפדפן</p>
        </div>
    </div>
</body>

</html>
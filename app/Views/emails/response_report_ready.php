<!DOCTYPE html>
<html lang="en" dir="ltr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>inspectoAI response report</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background-color: #f5f5f5;
            padding: 20px;
            direction: ltr;
            text-align: left;
        }

        .email-container {
            max-width: 600px;
            margin: 0 auto;
            background-color: #ffffff;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
            direction: ltr;
        }

        .email-header {
            background: linear-gradient(135deg, #c0de22 0%, #29b252 100%);
            padding: 40px 30px;
            text-align: center;
            color: #ffffff;
            direction: ltr;
        }

        .email-header h1 {
            font-size: 28px;
            font-weight: 600;
        }

        .email-header p {
            font-size: 16px;
            opacity: 0.95;
        }

        .email-body {
            padding: 40px 30px;
            direction: ltr;
            text-align: left;
        }

        .greeting {
            font-size: 20px;
            color: #333333;
            margin-bottom: 20px;
            font-weight: 500;
            text-align: left;
        }

        .message {
            font-size: 16px;
            color: #555555;
            line-height: 1.6;
            margin-bottom: 30px;
            text-align: left;
        }

        .report-details {
            background-color: #f8f9fa;
            border-left: 4px solid #4CAF50;
            padding: 20px;
            margin-bottom: 30px;
            border-radius: 8px;
            direction: ltr;
        }

        .report-details h3 {
            font-size: 16px;
            color: #4CAF50;
            margin-bottom: 15px;
            font-weight: 600;
            text-align: left;
        }

        .detail-row {
            display: flex;
            justify-content: space-between;
            padding: 10px 0;
            border-bottom: 1px solid #e0e0e0;
            direction: ltr;
            text-align: left;
        }

        .detail-row:last-child {
            border-bottom: none;
        }

        .detail-label {
            font-weight: 600;
            color: #333333;
        }

        .detail-value {
            color: #666666;
        }

        .attachment-notice {
            background-color: #e8f4fd;
            border-left: 4px solid #2196F3;
            padding: 15px 20px;
            margin-bottom: 30px;
            border-radius: 8px;
            direction: ltr;
            text-align: left;
        }

        .attachment-notice strong {
            display: block;
            margin-bottom: 5px;
            font-size: 15px;
            text-align: left;
        }

        .email-footer {
            background-color: #f8f9fa;
            padding: 30px;
            text-align: center;
            border-top: 1px solid #e0e0e0;
            direction: ltr;
        }

        .footer-text {
            font-size: 14px;
            color: #666666;
            margin-bottom: 15px;
            text-align: center;
        }

        .footer-signature {
            font-size: 16px;
            color: #333333;
            font-weight: 600;
            margin-bottom: 5px;
            text-align: center;
        }

        .footer-company {
            font-size: 14px;
            color: #4CAF50;
            font-weight: 500;
            text-align: center;
        }

        .footer-links {
            margin-top: 20px;
            padding-top: 20px;
            border-top: 1px solid #e0e0e0;
            direction: ltr;
            text-align: center;
        }

        .footer-links a {
            color: #4CAF50;
            text-decoration: none;
            margin: 0 10px;
            font-size: 13px;
        }

        .footer-links a:hover {
            text-decoration: underline;
        }

        @media only screen and (max-width: 600px) {
            .email-body {
                padding: 30px 20px;
            }

            .email-header {
                padding: 30px 20px;
            }

            .email-header h1 {
                font-size: 24px;
            }
        }
    </style>
</head>

<body>
    <div class="email-container">
        <!-- Header -->
        <div class="email-header">
            <img src="<?= $baseUrl ?? base_url() ?>assets/email/logo.png" alt="inspectoAI Logo" style="max-width: 120px; height: auto;">
            <h1>inspectoAI</h1>
            <p>A smart system for managing report responses</p>
        </div>

        <!-- Body -->
        <div class="email-body">
            <div class="greeting">
                Hello<?= !empty($userName) ? ' ' . esc($userName) : '' ?>,
            </div>

            <div class="message">
                The response report you requested is ready and attached to this email! 🎉<br>
                You can download the file and view it whenever you like.
            </div>

            <!-- Report Details -->
            <div class="report-details">
                <h3>📋 Response report details</h3>
                <div class="detail-row">
                    <span class="detail-label">Report name:</span>
                    <span class="detail-value"><?= esc($reportTitle) ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Created:</span>
                    <span class="detail-value"><?= esc($reportDate) ?></span>
                </div>
            </div>

            <!-- Attachment Notice -->
            <div class="attachment-notice">
                <strong>📎 Attachment</strong>
                Your response report is attached to this email as a PDF. Open the attachment to download and view it.
            </div>
        </div>

        <!-- Footer -->
        <div class="email-footer">
            <div class="footer-signature">Best regards,</div>
            <div class="footer-company">The inspectoAI team</div>

            <div class="footer-text">
                We'd love to hear your feedback and help with any question
            </div>

            <div class="footer-links">
                <a href="https://snap-report.net">Website</a> |
                <a href="mailto:support@simpleai.co.il">Support</a> |
                <a href="https://snap-report.net/contact">Contact us</a>
            </div>
        </div>
    </div>
</body>

</html>

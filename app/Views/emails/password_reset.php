<!DOCTYPE html>
<html dir="ltr" lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        body {
            font-family: Arial, sans-serif;
            line-height: 1.6;
            color: #333;
            background-color: #f4f4f4;
            margin: 0;
            padding: 0;
        }

        .container {
            max-width: 600px;
            margin: 40px auto;
            background: #ffffff;
            border-radius: 10px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
            overflow: hidden;
            direction: ltr;
        }

        .header {
            background: linear-gradient(135deg, #c0de22 0%, #29b252 100%);
            color: white !important;
            padding: 40px 30px;
            text-align: center;
        }

        .header img {
            max-width: 120px;
            height: auto;
        }

        .header h1 {
            margin: 0 0 0 0;
            font-size: 28px;
            font-weight: 600;
        }

        .header p {
            margin: 0;
            font-size: 16px;
            opacity: 0.95;
        }

        .content {
            padding: 40px 30px;
        }

        .content p {
            margin-bottom: 20px;
            text-align: left;
        }

        .code-container {
            background: #f8f9fa;
            border: 2px dashed #23b054;
            border-radius: 10px;
            padding: 30px;
            margin: 30px 0;
            text-align: center;
        }

        .code {
            font-size: 36px;
            font-weight: bold;
            color: #23b054;
            letter-spacing: 8px;
            font-family: 'Courier New', monospace;
            user-select: all;
        }

        .code-label {
            font-size: 14px;
            color: #666;
            margin-bottom: 10px;
        }

        .copy-instruction {
            font-size: 12px;
            color: #999;
            margin-top: 10px;
        }

        .footer {
            background: #f8f9fa;
            padding: 20px 30px;
            text-align: center;
            color: #666;
            font-size: 14px;
            border-top: 1px solid #e0e0e0;
        }

        .warning {
            background: #fff3cd;
            border: 1px solid #ffc107;
            border-radius: 5px;
            padding: 15px;
            margin: 20px 0;
            text-align: left;
        }
    </style>
</head>

<body>
    <div class="container">
        <div class="header">
            <img src="<?= base_url('assets/email/logo.png') ?>" alt="inspectoAI Logo" style="max-width: 120px; height: auto;">
            <h1>inspectoAI</h1>
            <p>A smart system for managing reports</p>
        </div>
        <div class="content">
            <p>Hello <?= esc($userName) ?>,</p>
            <p>We received a request to reset your inspectoAI password.</p>
            <p>Use this code to confirm it's you:</p>

            <div class="code-container">
                <div class="code-label">Your verification code:</div>
                <div class="code"><?= esc($code) ?></div>
                <div class="copy-instruction">You can select and copy the code</div>
            </div>

            <div class="warning">
                <strong>⚠️ Please note:</strong> this code is valid for 10 minutes only.
            </div>

            <p>If you didn't ask to reset your password, you can ignore this email. Your password stays the same.</p>
        </div>
        <div class="footer">
            <p>This email was sent automatically. Please don't reply to it.</p>
            <p>&copy; <?= date('Y') ?> inspectoAI. All rights reserved.</p>
        </div>
    </div>
</body>

</html>

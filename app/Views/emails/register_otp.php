<?php
$otp = $otp ?? '';
$expiresMinutes = $expiresMinutes ?? 15;
$baseUrl = $baseUrl ?? base_url();
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Your inspectoAI sign-up code</title>
    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 24px;
            background-color: #f5f5f5;
            color: #333333;
            direction: ltr;
            font-family: 'Segoe UI', Tahoma, Arial, sans-serif;
            text-align: left;
        }

        .email-container {
            max-width: 600px;
            margin: 0 auto;
            overflow: hidden;
            border: 1px solid #e4e4e4;
            border-radius: 8px;
            background-color: #ffffff;
        }

        .email-header {
            padding: 32px 24px;
            background: linear-gradient(135deg, #c0de22 0%, #29b252 100%);
            color: #ffffff;
            text-align: center;
        }

        .email-header img {
            display: block;
            max-width: 120px;
            height: auto;
            margin: 0 auto 12px;
        }

        .email-header h1 {
            margin: 0;
            font-size: 28px;
        }

        .email-body {
            padding: 36px 30px;
        }

        .email-body h2 {
            margin: 0 0 18px;
            font-size: 21px;
        }

        .email-body p {
            margin: 0 0 18px;
            color: #555555;
            font-size: 16px;
            line-height: 1.7;
        }

        .otp-code {
            margin: 28px 0;
            padding: 20px;
            border: 1px solid #dfe8c3;
            border-left: 4px solid #29b252;
            border-radius: 8px;
            background-color: #f8faf3;
            color: #1f2937;
            direction: ltr;
            font-size: 34px;
            font-weight: 700;
            letter-spacing: 8px;
            text-align: center;
        }

        .email-footer {
            padding: 24px 30px;
            border-top: 1px solid #e4e4e4;
            background-color: #f8f9fa;
            color: #666666;
            font-size: 14px;
            line-height: 1.6;
            text-align: center;
        }

        @media only screen and (max-width: 600px) {
            body {
                padding: 12px;
            }

            .email-body {
                padding: 28px 20px;
            }

            .otp-code {
                font-size: 30px;
                letter-spacing: 6px;
            }
        }
    </style>
</head>

<body>
    <div class="email-container">
        <div class="email-header">
            <img src="<?= esc(rtrim($baseUrl, '/') . '/assets/email/logo.png') ?>" alt="inspectoAI">
            <h1>inspectoAI</h1>
        </div>

        <div class="email-body">
            <h2>Hello,</h2>
            <p>Your inspectoAI sign-up code is:</p>

            <div class="otp-code"><?= esc($otp) ?></div>

            <p>The code is valid for <?= esc($expiresMinutes) ?> minutes.</p>
            <p>If you didn't ask to sign up, you can ignore this email.</p>
        </div>

        <div class="email-footer">
            Best regards,<br>
            The inspectoAI team
        </div>
    </div>
</body>

</html>

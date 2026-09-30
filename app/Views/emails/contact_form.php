<!DOCTYPE html>
<html dir="rtl" lang="he">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>פנייה חדשה מאתר inspectoAI</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            line-height: 1.6;
            color: #333;
            background-color: #f4f4f4;
            padding: 20px;
        }

        .container {
            max-width: 600px;
            margin: 0 auto;
            background: white;
            padding: 30px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
        }

        .header {
            text-align: center;
            border-bottom: 3px solid #4CAF50;
            padding-bottom: 20px;
            margin-bottom: 30px;
        }

        .header h1 {
            color: #4CAF50;
            margin: 0;
        }

        .info-row {
            margin-bottom: 15px;
            padding: 10px;
            background: #f9f9f9;
            border-right: 4px solid #4CAF50;
        }

        .label {
            font-weight: bold;
            color: #555;
            display: inline-block;
            min-width: 100px;
        }

        .value {
            color: #333;
        }

        .message-box {
            background: #f9f9f9;
            padding: 20px;
            border-radius: 5px;
            margin-top: 20px;
            border: 1px solid #ddd;
        }

        .footer {
            text-align: center;
            margin-top: 30px;
            padding-top: 20px;
            border-top: 1px solid #ddd;
            color: #666;
            font-size: 12px;
        }
    </style>
</head>

<body>
    <div class="container">
        <div class="header">
            <h1>📧 פנייה חדשה מטופס יצירת קשר</h1>
        </div>

        <div class="info-row">
            <span class="label">שם השולח:</span>
            <span class="value"><?= esc($name) ?></span>
        </div>

        <div class="info-row">
            <span class="label">אימייל:</span>
            <span class="value"><?= esc($email) ?></span>
        </div>

        <?php if (!empty($phone)): ?>
            <div class="info-row">
                <span class="label">טלפון:</span>
                <span class="value"><?= esc($phone) ?></span>
            </div>
        <?php endif; ?>

        <div class="info-row">
            <span class="label">נושא:</span>
            <span class="value"><?= esc($subject) ?></span>
        </div>

        <div class="info-row">
            <span class="label">משתמש רשום:</span>
            <span class="value"><?= esc($user_name) ?> (<?= esc($user_email) ?>)</span>
        </div>

        <div class="info-row">
            <span class="label">תאריך:</span>
            <span class="value"><?= esc($sent_at) ?></span>
        </div>

        <div class="message-box">
            <strong>תוכן ההודעה:</strong>
            <p><?= nl2br(esc($message)) ?></p>
        </div>

        <div class="footer">
            <p>הודעה זו נשלחה אוטומטית ממערכת inspectoAI</p>
        </div>
    </div>
</body>

</html>
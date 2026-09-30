<?php
// Built-in roles are stored with Hebrew names; show them in English.
$builtInRoles = ['מנהל ארגון' => 'Organization manager', 'מנהל פרויקט' => 'Project manager', 'עובד' => 'Employee'];
$roleLabel = !empty($roleName) ? ($builtInRoles[$roleName] ?? $roleName) : '';
?>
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

        .header h1 {
            margin: 0;
            font-size: 28px;
            font-weight: 600;
        }

        .content {
            padding: 40px 30px;
        }

        .content p {
            margin-bottom: 20px;
            text-align: left;
        }

        .cta {
            text-align: center;
            margin: 32px 0;
        }

        .cta a {
            display: inline-block;
            background: linear-gradient(135deg, #c0de22 0%, #29b252 100%);
            color: #ffffff !important;
            text-decoration: none;
            font-size: 18px;
            font-weight: 600;
            padding: 16px 40px;
            border-radius: 8px;
        }

        .link-fallback {
            font-size: 13px;
            color: #666;
            word-break: break-all;
            text-align: center;
        }

        .footer {
            padding: 20px 30px;
            text-align: center;
            font-size: 13px;
            color: #999;
            border-top: 1px solid #eee;
        }
    </style>
</head>

<body>
    <div class="container">
        <div class="header">
            <h1>inspectoAI</h1>
        </div>
        <div class="content">
            <p>Hello,</p>
            <p>
                You've been invited to join
                <strong><?= esc($organizationName) ?></strong>
                on inspectoAI<?php if ($roleLabel !== ''): ?>
                    as <strong><?= esc($roleLabel) ?></strong><?php endif; ?>.
            </p>
            <p>Click the button to finish signing up and create a password:</p>
            <div class="cta">
                <a href="<?= esc($inviteUrl, 'attr') ?>">Join the organization</a>
            </div>
            <p class="link-fallback">
                If the button doesn't work, copy this link into your browser:<br>
                <?= esc($inviteUrl) ?>
            </p>
            <p style="font-size:13px;color:#888;text-align:center;">
                The invitation is valid until <?= esc($expiresAt) ?>.
            </p>
        </div>
        <div class="footer">
            If you weren't expecting this invitation, you can ignore this email.
        </div>
    </div>
</body>

</html>

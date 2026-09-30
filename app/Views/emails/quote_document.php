<?php
/**
 * Email that carries a price quote or invoice to the contractor's client.
 *
 * @var string      $locale
 * @var string      $dir
 * @var array       $labels
 * @var string      $recipientName
 * @var string      $documentTitle
 * @var string      $documentNumber
 * @var string|null $projectName
 * @var string      $contractorName
 * @var string|null $totalFormatted
 * @var string      $link
 * @var bool        $isInvoice
 */
$labels = $labels ?? [];
$dir    = ($dir ?? 'ltr') === 'rtl' ? 'rtl' : 'ltr';
$align  = $dir === 'rtl' ? 'right' : 'left';
?>
<!DOCTYPE html>
<html lang="<?= esc($locale ?? 'en') ?>" dir="<?= $dir ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= esc(($documentTitle ?? '') . ' ' . ($documentNumber ?? '')) ?></title>
</head>

<body style="margin:0;padding:20px;background:#f5f5f5;font-family:'Segoe UI',Tahoma,Arial,sans-serif;direction:<?= $dir ?>;text-align:<?= $align ?>;">
    <div style="max-width:600px;margin:0 auto;background:#ffffff;border-radius:12px;overflow:hidden;box-shadow:0 4px 12px rgba(0,0,0,0.1);">
        <div style="background:linear-gradient(135deg,#c0de22 0%,#29b252 100%);padding:32px 28px;color:#ffffff;text-align:center;">
            <div style="font-size:14px;opacity:0.9;"><?= esc($contractorName ?? '') ?></div>
            <div style="font-size:26px;font-weight:700;margin-top:6px;"><?= esc($documentTitle ?? '') ?> <?= esc($documentNumber ?? '') ?></div>
            <?php if (!empty($projectName)): ?>
                <div style="font-size:14px;margin-top:4px;opacity:0.9;"><?= esc($projectName) ?></div>
            <?php endif; ?>
        </div>

        <div style="padding:28px;color:#333333;font-size:15px;line-height:1.6;">
            <p style="margin:0 0 14px;"><?= esc($labels['email_greeting'] ?? 'Hello') ?><?= !empty($recipientName) ? ' ' . esc($recipientName) : '' ?>,</p>
            <p style="margin:0 0 20px;">
                <?= esc(!empty($isInvoice) ? ($labels['email_intro_invoice'] ?? '') : ($labels['email_intro_quote'] ?? '')) ?>
            </p>

            <?php if (!empty($totalFormatted)): ?>
                <p style="margin:0 0 20px;font-size:17px;"><strong><?= esc($labels['email_total'] ?? 'Total') ?>:</strong> <?= esc($totalFormatted) ?></p>
            <?php endif; ?>

            <div style="text-align:center;margin:26px 0;">
                <a href="<?= esc($link ?? '', 'attr') ?>"
                    style="display:inline-block;background:#29b252;color:#ffffff;text-decoration:none;padding:14px 34px;border-radius:10px;font-weight:700;font-size:16px;">
                    <?= esc(!empty($isInvoice) ? ($labels['email_button_invoice'] ?? 'View') : ($labels['email_button_quote'] ?? 'Review')) ?>
                </a>
            </div>

            <p style="margin:24px 0 0;"><?= esc($labels['email_thanks'] ?? 'Thank you,') ?><br><strong><?= esc($contractorName ?? '') ?></strong></p>
        </div>

        <div style="background:#f8f9fa;padding:14px;text-align:center;color:#999999;font-size:12px;">inspectoAI</div>
    </div>
</body>

</html>

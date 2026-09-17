<!doctype html>
<html lang="en" dir="ltr">

<body style="margin:0;background:#f5f7fa;font-family:Arial,sans-serif;color:#263238">
    <div style="max-width:600px;margin:0 auto;padding:32px 16px">
        <div style="background:#fff;border:1px solid #e5e9ef;border-radius:8px;padding:28px;text-align:center">
            <h2 style="margin:0 0 18px;font-size:22px">An issue was assigned to you</h2>
            <p>Hello <?= esc($userName ?: ''); ?>,</p>
            <p>The issue <strong><?= esc($issueName ?: 'Untitled'); ?></strong> in the report <strong><?= esc($reportTitle ?: 'Untitled'); ?></strong> was assigned to you.</p>
            <p style="margin:24px 0 0">
                <a href="<?= esc($reportUrl); ?>" style="display:inline-block;background:#2eaf55;color:#fff;text-decoration:none;padding:11px 20px;border-radius:6px;font-weight:700">Open the report</a>
            </p>
        </div>
    </div>
</body>

</html>

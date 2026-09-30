<?php
// Make sure the variables are defined
$user = $user ?? [];
$organization = $organization ?? null;
$reportTheme = report_theme($organization);

// Prepare data from the user and the organization
// Organization-level header details take priority (controlled by the admin); fall back to the user details
$orgHeaderEmail   = $organization['header_email'] ?? '';
$orgHeaderWebsite = $organization['header_website'] ?? '';
$orgHeaderPhone   = $organization['header_phone'] ?? '';
$orgHeaderMobile  = $organization['header_phone_mobile'] ?? '';

$userEmail    = $orgHeaderEmail   !== '' ? $orgHeaderEmail   : ($user['email'] ?? null);
$websiteUrl   = $orgHeaderWebsite !== '' ? $orgHeaderWebsite : ($user['website_url'] ?? null);
$phoneNumber  = $orgHeaderPhone   !== '' ? $orgHeaderPhone   : ($user['phone'] ?? null);
$mobileNumber = $orgHeaderMobile  !== '' ? $orgHeaderMobile  : ($user['phone_mobile'] ?? null);
$organizationAddress = $organization['address'] ?? null;

// Organization logo - use base64 if provided, otherwise a regular URL
$organizationLogo = $organizationLogoBase64 ?? null;
$organizationName = 'Logo';

// If there is no base64, try to build a regular URL (for browser display)
if (empty($organizationLogo) && !empty($organization)) {
    $organizationName = $organization['name'] ?? 'Logo';
    if (!empty($organization['logo'])) {
        if (str_starts_with($organization['logo'], 'http://') || str_starts_with($organization['logo'], 'https://')) {
            $organizationLogo = $organization['logo'];
        } else {
            $logoPath = $organization['logo'];
            if (!str_starts_with($logoPath, 'uploads/')) {
                $logoPath = 'uploads/' . $logoPath;
            }
            $organizationLogo = base_url($logoPath);
        }
    }
} else if (!empty($organization)) {
    $organizationName = $organization['name'] ?? 'Logo';
}
?>
<style>
    .header-field {
        display: flex;
        align-items: flex-start;
        flex-direction: column;
        gap: 5px;
        white-space: nowrap;
        min-height: 28px;
    }
</style>
<div style="width: 100%;border-bottom: 3px solid <?= esc($reportTheme['primary']) ?>;padding: 55px; padding-top: 0; padding-bottom: 2mm; font-size: 9pt; direction: ltr; background: white; font-family: 'Rubik', 'Assistant', 'Arial', sans-serif;">
    <div style="display: flex; justify-content: space-between; align-items: stretch; gap: 15px;">
        <!-- Left: Email & Website -->
        <div class="header-field" style="min-width: 200px; flex-direction: column; justify-content: center;">
            <div class="header-field">
                <?php if (!empty($userEmail)): ?>
                    <div>
                        <strong style="font-weight: 600;">Email:</strong>
                        <span><?= esc($userEmail) ?></span>
                    </div>
                <?php endif; ?>
                <?php if (!empty($websiteUrl)): ?>
                    <div>
                        <strong style="font-weight: 600;">Website:</strong>
                        <span><?= esc($websiteUrl) ?></span>
                    </div>
                <?php endif; ?>
                <?php if (!empty($organizationAddress)): ?>
                    <div>
                        <strong style="font-weight: 600;">Address:</strong>
                        <span><?= esc($organizationAddress) ?></span>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Center: Logo -->
        <div style="flex: 1; text-align: center; display: flex; justify-content: center;">
            <?php if ($organizationLogo): ?>
                <div style="padding: 12px 20px; border-radius: 8px; text-align: center; display: inline-block;">
                    <img src="<?= esc($organizationLogo) ?>" alt="<?= esc($organizationName) ?>" style="max-height: 80px; max-width: 200px; object-fit: contain;">
                </div>
            <?php else: ?>
                <div style="background: #f5f5f5; padding: 15px 25px;padding-top: 10px; border-radius: 8px; border: 2px dashed #bdbdbd; text-align: center; display: inline-block;">
                    <div style="margin-bottom: 8px;">
                        <svg width="48" height="48" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" style="opacity: 0.4;">
                            <rect x="3" y="3" width="18" height="18" rx="2" stroke="#757575" stroke-width="2" />
                            <circle cx="8.5" cy="8.5" r="1.5" fill="#757575" />
                            <path d="M3 16L7 12L10 15L14 11L21 18V19C21 20.1 20.1 21 19 21H5C3.9 21 3 20.1 3 19V16Z" fill="#757575" />
                        </svg>
                    </div>
                    <div style="font-size: 10pt; font-weight: 600; color: #757575; line-height: 0.3;">
                        Your logo will appear here
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <!-- Right: Phone Numbers -->
        <div style="display: flex;min-width: 200px; flex-direction: column; justify-content: center;">
            <div class="header-field">
                <?php if (!empty($phoneNumber)): ?>
                    <div>
                        <strong style="font-weight: 600;">Phone Number:</strong>
                        <span><?= esc($phoneNumber) ?></span>
                    </div>
                <?php endif; ?>
                <?php if (!empty($mobileNumber)): ?>
                    <div>
                        <strong style="font-weight: 600;">Mobile:</strong>
                        <span><?= esc($mobileNumber) ?></span>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
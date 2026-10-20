<?php

use CodeIgniter\Router\RouteCollection;

/**
 * @var RouteCollection $routes
 */


// תופס כל OPTIONS ומחזיר 200 עם כותרות CORS
$routes->group('', ['filter' => 'cors:api'], static function (RouteCollection $routes): void {
    $routes->options('api/(:any)', static function () {});
});


$routes->group('api', ['namespace' => 'App\Controllers\Api', 'filter' => 'cors:api'], static function (RouteCollection $routes): void {


    $routes->post('register/send-otp', 'AuthController::sendRegisterOtp');
    $routes->post('register/verify-otp', 'AuthController::verifyRegisterOtp');
    $routes->post('register', 'AuthController::register');
    $routes->post('login', 'AuthController::login');


    // Google OAuth
    $routes->post('auth/google/token', 'AuthController::googleToken');

    // Apple Sign In
    $routes->post('auth/apple/token', 'AuthController::appleToken');

    // Token refresh (public — no JWT required)
    $routes->post('auth/refresh', 'AuthController::refreshToken');

    // Password Reset
    $routes->post('password/forgot', 'PasswordResetController::forgotPassword');
    $routes->post('password/verify-code', 'PasswordResetController::verifyCode');
    $routes->post('password/reset', 'PasswordResetController::resetPassword');

    // Organization invitations (public accept flow)
    $routes->get('invitations/(:segment)', 'InvitationController::show/$1');
    $routes->post('invitations/(:segment)/accept', 'InvitationController::accept/$1');

    // Settings (public read - only site_policy)
    $routes->get('settings/site_policy', 'SettingsController::get/site_policy');

    // Documents shared with a client by secret link (remote quote signing, invoices)
    $routes->get('public/quotes/(:segment)', 'PublicDocumentsController::quote/$1');
    $routes->post('public/quotes/(:segment)/sign', 'PublicDocumentsController::signQuote/$1');
    $routes->get('public/quotes/(:segment)/pdf', 'PublicDocumentsController::quotePdf/$1');
    $routes->get('public/invoices/(:segment)', 'PublicDocumentsController::invoice/$1');
    $routes->get('public/invoices/(:segment)/pdf', 'PublicDocumentsController::invoicePdf/$1');
});

// Apple Sign In callback (outside api group, no CORS needed)
$routes->post('auth/apple/callback', 'Api\AuthController::appleCallback');



$routes->group('api', ['namespace' => 'App\Controllers\Api', 'filter' => 'cors:api'], static function (RouteCollection $routes): void {
    $routes->get('me', 'AuthController::me');
    // Field reports from the app (e.g. an AR scan that never opened on a phone)
    $routes->post('diagnostics', 'DiagnosticsController::create');
    $routes->get('user/permissions', 'AuthController::permissions');
    $routes->post('auth/logout', 'AuthController::logout');

    // Contact Form
    $routes->post('contact', 'ContactController::submit');

    // Profile
    $routes->get('profile', 'ProfileController::getProfile');
    $routes->get('profile/view', 'ProfileController::viewProfile');
    $routes->get('profile/monthly-reports', 'ProfileController::getMonthlyReports');
    $routes->get('profile/pdf-usage', 'ProfileController::getPdfUsage');
    $routes->post('profile/update', 'ProfileController::update');
    $routes->post('profile/delete', 'ProfileController::delete');

    // Organization — employee management (Owner)
    $routes->get('organization/members/assignable', 'OrganizationMembersController::assignable');
    $routes->get('organization/members', 'OrganizationMembersController::index');
    $routes->post('organization/members/invite', 'OrganizationMembersController::invite');
    $routes->post('organization/members/create', 'OrganizationMembersController::createDirect');
    $routes->put('organization/members/(:num)/role', 'OrganizationMembersController::updateRole/$1');
    $routes->delete('organization/members/(:num)', 'OrganizationMembersController::remove/$1');
    $routes->post('organization/members/invitations/(:num)/resend', 'OrganizationMembersController::resendInvite/$1');
    $routes->delete('organization/members/invitations/(:num)', 'OrganizationMembersController::revokeInvite/$1');

    // Organization — roles
    $routes->get('organization/roles', 'OrganizationRolesController::index');
    $routes->post('organization/roles', 'OrganizationRolesController::create');
    $routes->put('organization/roles/(:num)', 'OrganizationRolesController::update/$1');
    $routes->delete('organization/roles/(:num)', 'OrganizationRolesController::delete/$1');

    // Organization — profile (Owner-controlled header/branding)
    $routes->get('organization/profile', 'OrganizationProfileController::show');
    $routes->post('organization/profile', 'OrganizationProfileController::update');

    // Accept invitation as an existing authenticated user
    $routes->post('organization/join/(:segment)', 'InvitationController::acceptExisting/$1');

    // Subscription Plans
    $routes->get('subscription/plans', 'SubscriptionController::getPlans');
    $routes->get('subscription/current', 'SubscriptionController::getCurrentSubscription');

    // Subscription Management (New)
    $routes->get('subscriptions/details', 'SubscriptionsController::details');
    $routes->get('subscriptions/invoices', 'SubscriptionsController::invoices');
    $routes->get('subscriptions/history', 'SubscriptionsController::history');
    $routes->post('subscriptions/cancel', 'SubscriptionsController::cancel');
    $routes->post('subscriptions/renew', 'SubscriptionsController::renew');
    $routes->post('subscriptions/update-payment', 'SubscriptionsController::updatePayment');
    $routes->post('subscriptions/update-invoice-name', 'SubscriptionsController::updateInvoiceName');

    // CardCom Payment Gateway
    $routes->post('payment/cardcom/init', 'CardComController::init');
    $routes->post('payment/cardcom/invoice-name', 'CardComController::updateInvoiceName');
    $routes->post('payment/cardcom/free-checkout', 'CardComController::freeCheckout'); // 100% coupon — skip payment
    $routes->post('payment/cardcom/charge-token', 'CardComController::chargeToken'); // For cron/admin use

    // Payment Tokens Management
    $routes->get('payment-tokens', 'PaymentTokenController::index'); // List all tokens
    $routes->get('payment-tokens/default', 'PaymentTokenController::getDefault'); // Get default token
    $routes->put('payment-tokens/(:num)/set-default', 'PaymentTokenController::setDefault/$1'); // Set as default
    $routes->delete('payment-tokens/(:num)', 'PaymentTokenController::delete/$1'); // Delete token

    // Users CRUD
    $routes->get('users', 'UsersController::index');
    $routes->post('users/avatar', 'UsersController::uploadAvatar');
    $routes->get('users/non-admins-count', 'UsersController::countNonAdmins');
    $routes->get('users/pending-count', 'UsersController::countPending');
    $routes->get('users/(:num)', 'UsersController::show/$1'); // משתמש לפי ID
    $routes->post('users', 'UsersController::create');      // יצירת משתמש
    $routes->put('users/self', 'UsersController::updateSelf');
    $routes->put('users/admin/(:num)', 'UsersController::updateAdmin/$1');
    $routes->post('users/admin/(:num)/impersonate', 'UsersController::impersonate/$1');
    $routes->delete('users/(:num)', 'UsersController::delete/$1'); // מחיקת משתמש

    // Admin Organizations
    $routes->get('admin/organizations', 'AdminOrganizationsController::index');
    $routes->put('admin/organizations/(:num)/report-border-color', 'AdminOrganizationsController::updateReportBorderColor/$1');

    // Admin Categories CRUD
    $routes->get('admin/categories', 'AdminCategoryController::index');
    $routes->post('admin/categories/push', 'AdminCategoryController::pushCategories');
    $routes->get('admin/categories/(:num)', 'AdminCategoryController::show/$1');
    $routes->post('admin/categories', 'AdminCategoryController::create');
    $routes->put('admin/categories/(:num)', 'AdminCategoryController::update/$1');
    $routes->delete('admin/categories/(:num)', 'AdminCategoryController::delete/$1');

    // Admin Areas CRUD
    $routes->get('admin/areas', 'AdminAreasController::index');
    $routes->post('admin/areas/push', 'AdminAreasController::pushAreas');
    $routes->get('admin/areas/(:num)', 'AdminAreasController::show/$1');
    $routes->post('admin/areas', 'AdminAreasController::create');
    $routes->put('admin/areas/(:num)', 'AdminAreasController::update/$1');
    $routes->delete('admin/areas/(:num)', 'AdminAreasController::delete/$1');
    $routes->post('admin/areas/(:num)/tags', 'AdminAreasController::attachTags/$1');

    // Admin Standards CRUD
    $routes->post('admin/standards/push', 'AdminStandardController::pushStandards');
    $routes->get('admin/standards', 'AdminStandardController::index');
    $routes->get('admin/standards/(:num)', 'AdminStandardController::show/$1');
    $routes->post('admin/standards', 'AdminStandardController::create');
    $routes->post('admin/standards/(:num)', 'AdminStandardController::update/$1'); // POST עם _method=PUT לתמיכה ב-FormData
    $routes->put('admin/standards/(:num)', 'AdminStandardController::update/$1');
    $routes->delete('admin/standards/(:num)', 'AdminStandardController::delete/$1');

    // Admin Settings
    $routes->get('admin/settings', 'AdminSettingsController::index');
    $routes->post('admin/settings/ai', 'AdminSettingsController::saveAIConfig');
    $routes->post('admin/settings/response-prompt', 'AdminSettingsController::saveResponsePrompt');
    $routes->post('admin/settings/takeoff-prompt', 'AdminSettingsController::saveQuoteTakeoffPrompt');
    $routes->post('admin/settings/policy', 'AdminSettingsController::saveSitePolicy');
    $routes->post('admin/settings/credentials', 'AdminSettingsController::saveCredentials');

    // Settings Management (admin only)
    $routes->get('settings', 'SettingsController::index'); // Get all settings
    $routes->get('settings/(:segment)', 'SettingsController::get/$1'); // Get specific setting (protected)
    $routes->put('settings/(:segment)', 'SettingsController::update/$1'); // Update setting

    // Admin Standard Categories
    $routes->get('admin/standard-categories', 'AdminStandardController::getStandardCategories');
    $routes->post('admin/standard-categories', 'AdminStandardController::createStandardCategory');
    $routes->delete('admin/standard-categories/(:num)', 'AdminStandardController::deleteStandardCategory/$1');

    // Client-side Standards (active only)
    $routes->get('standards', 'AdminStandardController::getActive');
    $routes->post('standards/delta', 'AdminStandardController::delta');
    $routes->get('standard-categories', 'AdminStandardController::getActiveStandardCategories');

    // Tags (Client-side - active only)
    $routes->get('tags', 'TagsController::index');

    // Admin Coupons CRUD
    $routes->get('admin/coupons', 'AdminCouponController::index');
    $routes->post('admin/coupons', 'AdminCouponController::create');
    $routes->put('admin/coupons/(:num)', 'AdminCouponController::update/$1');
    $routes->delete('admin/coupons/(:num)', 'AdminCouponController::delete/$1');

    // Admin User Control (per-user control page)
    $routes->get('admin/user-control/(:num)/overview', 'AdminUserControlController::overview/$1');
    $routes->get('admin/user-control/(:num)/reports', 'AdminUserControlController::reports/$1');
    $routes->post('admin/user-control/(:num)/reports/(:segment)/generate', 'AdminUserControlController::generateTest/$1/$2');
    $routes->post('admin/user-control/(:num)/reports/(:segment)/send-test-email', 'AdminUserControlController::sendTestEmail/$1/$2');

    // Client coupon validation
    $routes->post('coupons/validate', 'CouponController::validateCoupon');

    // Admin Tags CRUD
    $routes->post('admin/tags/push', 'TagsController::push');
    $routes->get('admin/tags/all', 'TagsController::all');
    $routes->post('admin/tags', 'TagsController::create');
    $routes->put('admin/tags/(:num)', 'TagsController::update/$1');
    $routes->delete('admin/tags/(:num)', 'TagsController::delete/$1');
    $routes->post('admin/tags/(:num)/restore', 'TagsController::restore/$1');

    // Subscriptions CRUD
    $routes->get('subscriptions', 'SubscriptionsController::index');
    $routes->get('subscriptions/self', 'SubscriptionsController::getSelf');
    $routes->post('subscriptions', 'SubscriptionsController::create');
    $routes->put('subscriptions/(:num)', 'SubscriptionsController::update/$1');
    $routes->get('subscriptions/(:num)/paypal-details', 'SubscriptionsController::getPayPalDetails/$1');
    $routes->get('subscriptions/(:num)/invoices', 'SubscriptionsController::getInvoices/$1');
    $routes->get('subscriptions/(:num)/org-history', 'SubscriptionsController::getOrgHistory/$1');
    $routes->post('subscriptions/(:num)/freeze', 'SubscriptionsController::freeze/$1');
    $routes->post('subscriptions/(:num)/unfreeze', 'SubscriptionsController::unfreeze/$1');
    $routes->post('subscriptions/(:num)/change-plan', 'SubscriptionsController::changePlan/$1');
    $routes->put('subscriptions/self/(:num)', 'SubscriptionsController::updateSelf/$1');
    $routes->post('subscriptions/self/(:num)/start-update-payment-method', 'SubscriptionsController::startUpdatePaymentMethod/$1');
    $routes->post('subscriptions/self/(:num)/finish-update-payment-method', 'SubscriptionsController::finishUpdatePaymentMethod/$1');
    $routes->put('subscriptions/self/cancel/(:num)', 'SubscriptionsController::cancelSelf/$1');
    $routes->delete('subscriptions/(:num)', 'SubscriptionsController::delete/$1');

    // Invoices CRUD
    $routes->get('invoices', 'InvoicesController::index');
    $routes->get('invoices/self', 'InvoicesController::getSelf');
    $routes->get('invoices/(:num)', 'InvoicesController::show/$1');

    // Payments CRUD
    $routes->post('payments/create-subscription-payment-intent', 'PaymentsController::createSubscriptionPaymentIntent');
    $routes->post('payments/create-checkout-session', 'PaymentsController::createCheckoutSession');
    $routes->post('payments/activate-subscription', 'PaymentsController::activateSubscription');
    $routes->post('payments/start-update-payment-method/(:num)', 'PaymentsController::startUpdatePaymentMethod/$1');
    $routes->post('payments/finish-update-payment-method/(:num)', 'PaymentsController::finishUpdatePaymentMethod/$1');


    // Plans CRUD
    $routes->get('plans', 'PlansController::index');
    $routes->post('plans', 'PlansController::create');
    $routes->post('plans/(:num)/sync-paypal', 'PlansController::syncToPayPal/$1');
    $routes->put('plans/(:num)', 'PlansController::update/$1');
    $routes->delete('plans/(:num)', 'PlansController::delete/$1');



    // Reports CRUD
    $routes->get('reports', 'ReportController::index');
    $routes->get('reports/(:segment)', 'ReportController::show/$1');
    $routes->get('reports/(:segment)/full', 'ReportController::getFull/$1');
    $routes->post('reports', 'ReportController::create');
    $routes->post('reports/(:segment)/duplicate', 'ReportController::duplicate/$1');
    $routes->put('reports/(:segment)', 'ReportController::update/$1');
    $routes->delete('reports/(:segment)', 'ReportController::delete/$1');

    // Report exports (additive API; existing report contracts remain unchanged)
    $routes->post('report-exports/excel', 'ReportExportController::excel');

    // Organization-wide folders (offline-first, additive API)
    $routes->get('folders/status', 'OrganizationFoldersController::status');
    $routes->get('folders/snapshot', 'OrganizationFoldersController::snapshot');
    $routes->post('folders/bootstrap', 'OrganizationFoldersController::bootstrap');
    $routes->post('folders/sync', 'OrganizationFoldersController::sync');
    $routes->get('folders/(:segment)/files', 'OrganizationFolderFilesController::index/$1');
    $routes->post('folders/(:segment)/files', 'OrganizationFolderFilesController::upload/$1');
    $routes->get('folder-files/counts', 'OrganizationFolderFilesController::counts');
    $routes->get('folder-files/(:segment)', 'OrganizationFolderFilesController::view/$1');
    $routes->put('folder-files/(:segment)/move', 'OrganizationFolderFilesController::move/$1');
    $routes->put('folder-files/(:segment)/rename', 'OrganizationFolderFilesController::rename/$1');
    $routes->delete('folder-files/(:segment)', 'OrganizationFolderFilesController::delete/$1');

    // Inspectors CRUD
    $routes->get('inspectors', 'InspectorsController::index');
    $routes->get('inspectors/(:segment)', 'InspectorsController::show/$1');
    $routes->post('inspectors', 'InspectorsController::create');
    $routes->put('inspectors/(:segment)', 'InspectorsController::update/$1');
    $routes->delete('inspectors/(:segment)', 'InspectorsController::delete/$1');
    $routes->post('inspectors/(:segment)/set-default', 'InspectorsController::setDefault/$1');

    // Sync API - Two-Way Sync Endpoints
    $routes->post('sync/reports/delta', 'SyncController::reportsDelta');
    $routes->post('sync/reports/push', 'SyncController::reportsPush');
    $routes->post('sync/reports/pull', 'SyncController::reportsPull');
    $routes->post('sync/reports/delete', 'SyncController::deleteReport');
    $routes->post('sync/reports/restore', 'SyncController::restoreReport');
    $routes->post('sync/reports/cleanup', 'SyncController::cleanupDeleted');

    // Sync Issues
    $routes->post('sync/issues/delta', 'SyncController::issuesDelta');
    $routes->post('sync/issues/push', 'SyncController::issuesPush');
    $routes->post('sync/issues/pull', 'SyncController::issuesPull');
    $routes->post('sync/issues/upload-image', 'SyncController::uploadIssueImage');
    $routes->post('sync/issues/upload-standard', 'SyncController::uploadIssueStandard');

    // Sync Report Categories
    $routes->post('sync/report-categories/delta', 'SyncController::reportCategoriesDelta');
    $routes->post('sync/report-categories/push', 'SyncController::reportCategoriesPush');
    $routes->post('sync/report-categories/pull', 'SyncController::reportCategoriesPull');

    // Sync My Categories (קטגוריות מותאמות אישית - לסנכרון בלבד!)
    $routes->get('sync/my-categories', 'SyncController::myCategories');
    $routes->post('sync/my-categories', 'SyncController::myCategoriesPush');

    $routes->post('sync/image/upload', 'SyncController::uploadImage');

    // Sync Response Reports
    $routes->post('sync/response-reports/push', 'SyncController::responseReportsPush');
    $routes->post('sync/response-reports/pull', 'SyncController::responseReportsPull');
    $routes->post('sync/response-reports/upload-pdf', 'SyncController::uploadResponseReportPdf');
    $routes->post('sync/response-reports/upload-claim-image', 'SyncController::uploadResponseClaimImage');

    // Sync Work Logs
    $routes->post('sync/work-logs/delta', 'SyncController::workLogsDelta');
    $routes->post('sync/work-logs/push', 'SyncController::workLogsPush');
    $routes->post('sync/work-logs/pull', 'SyncController::workLogsPull');

    // My Categories CRUD (בקשות שוטפות - ללא deleted_at)
    $routes->get('my-categories', 'MyCategoriesController::index');
    $routes->get('my-categories/(:segment)', 'MyCategoriesController::show/$1');
    $routes->post('my-categories', 'MyCategoriesController::create');
    $routes->put('my-categories/(:segment)', 'MyCategoriesController::update/$1');
    $routes->delete('my-categories/(:segment)', 'MyCategoriesController::delete/$1');
    $routes->get('sync/user/profile', 'SyncController::userProfile');

    // Categories
    $routes->get('categories', 'IssueController::getCategories');

    // Areas
    $routes->get('areas', 'AreasController::index');

    // Issues CRUD
    $routes->get('reports/(:segment)/issues', 'IssueController::getIssues/$1');
    $routes->get('issues/defect-autocomplete', 'IssueController::defectAutocomplete'); // חיפוש חכם לאוטוקומפליט
    $routes->get('issues/(:segment)', 'IssueController::getIssue/$1');
    $routes->post('issues', 'IssueController::createIssue');
    $routes->post('issues/ai-generate', 'IssueController::generateAiIssue');
    $routes->post('issues/(:segment)/assignment-notification/resend', 'IssueController::resendAssignmentNotification/$1');
    $routes->put('issues/(:segment)', 'IssueController::updateIssue/$1');
    $routes->delete('issues/(:segment)', 'IssueController::deleteIssue/$1');

    // Image uploads (for offline sync)
    $routes->post('issues/upload-image', 'IssueController::uploadImage');
    $routes->post('issues/upload-standard-image', 'IssueController::uploadStandardImage');

    // Reorder (Drag & Drop ordering) — persists display_order transactionally
    $routes->post('reports/(:segment)/categories/reorder', 'ReorderController::categories/$1');
    $routes->post('categories/(:segment)/issues/reorder', 'ReorderController::issues/$1');
    $routes->post('issues/(:segment)/images/reorder', 'ReorderController::images/$1');

    // Report Settings (per organization)
    $routes->get('report-settings', 'ReportSettingsController::index');
    $routes->post('report-settings', 'ReportSettingsController::save');
    $routes->post('report-settings/upload-signature', 'ReportSettingsController::uploadSignature');

    // App Settings - FAQs CRUD
    $routes->get('app-settings/faqs', 'AppSettingsController::index');
    $routes->post('app-settings/faqs', 'AppSettingsController::create');
    $routes->put('app-settings/faqs/(:num)', 'AppSettingsController::update/$1');
    $routes->delete('app-settings/faqs/(:num)', 'AppSettingsController::delete/$1');

    // App Settings - Contact form
    $routes->post('app-settings/contact', 'AppSettingsController::contact');

    // Admin Settings (PayPal mode toggle)
    $routes->get('admin/settings/paypal-mode', '\App\Controllers\Admin\Settings::paypalModeGet');
    $routes->post('admin/settings/paypal-mode', '\App\Controllers\Admin\Settings::paypalModePost');


    // =========================================================================
    // Response Reports (דוח תגובה)
    // =========================================================================
    $routes->get('response-reports/list', 'ResponseReportController::list');
    $routes->post('response-reports', 'ResponseReportController::create');
    $routes->get('response-reports/(:segment)', 'ResponseReportController::show/$1');
    $routes->put('response-reports/(:segment)', 'ResponseReportController::update/$1');
    $routes->delete('response-reports/(:segment)', 'ResponseReportController::delete/$1');
    $routes->post('response-reports/(:segment)/pdf-to-images', 'ResponseReportController::pdfToImages/$1');
    $routes->post('response-reports/(:segment)/upload-pdf', 'ResponseReportController::uploadPdf/$1');
    $routes->post('response-reports/(:segment)/extract-claims', 'ResponseReportController::extractClaims/$1');
    $routes->post('response-reports/(:segment)/claims', 'ResponseReportController::addClaim/$1');
    $routes->post('response-reports/(:segment)/reorder', 'ResponseReportController::reorderClaims/$1');
    $routes->put('response-reports/claims/(:segment)', 'ResponseReportController::updateClaim/$1');
    $routes->delete('response-reports/claims/(:segment)', 'ResponseReportController::deleteClaim/$1');
    $routes->post('response-reports/claims/(:segment)/upload-image', 'ResponseReportController::uploadClaimImage/$1');
    $routes->post('response-reports/claims/images/(:segment)/update', 'ResponseReportController::updateClaimImage/$1');
    $routes->delete('response-reports/claims/images/(:segment)', 'ResponseReportController::deleteClaimImage/$1');
    $routes->post('response-reports/(:segment)/generate-pdf', 'ResponseReportController::generatePdf/$1');


    // =========================================================================
    // Work Log (יומן עבודה)
    // =========================================================================
    $routes->get('work-logs', 'WorkLogController::list');
    $routes->post('work-logs', 'WorkLogController::create');
    $routes->get('work-logs/(:segment)', 'WorkLogController::show/$1');
    $routes->get('work-logs/(:segment)/full', 'WorkLogController::getFull/$1');
    $routes->put('work-logs/(:segment)', 'WorkLogController::update/$1');
    $routes->delete('work-logs/(:segment)', 'WorkLogController::delete/$1');
    $routes->post('work-logs/(:segment)/upload-note-image', 'WorkLogController::uploadNoteImage/$1');
    $routes->post('work-logs/(:segment)/generate-pdf', 'WorkLogController::generatePdf/$1');
    $routes->post('work-logs/(:segment)/duplicate', 'WorkLogController::duplicate/$1');

    // =========================================================================
    // PDF Generation Routes
    // =========================================================================
    // שמירת PDF בשרת (API)
    $routes->post('pdf/save/(:segment)', 'PdfController::save/$1');

    // =========================================================================
    // Supervision Reports (דוח פיקוח - סיכום ממצאים)
    // =========================================================================
    $routes->get('supervision-reports', 'SupervisionController::list');
    $routes->post('supervision-reports', 'SupervisionController::create');
    $routes->get('supervision-reports/(:segment)', 'SupervisionController::show/$1');
    $routes->get('supervision-reports/(:segment)/full', 'SupervisionController::getFull/$1');
    $routes->put('supervision-reports/(:segment)', 'SupervisionController::update/$1');
    $routes->delete('supervision-reports/(:segment)', 'SupervisionController::delete/$1');
    $routes->post('supervision-reports/(:segment)/upload-note-image', 'SupervisionController::uploadNoteImage/$1');
    $routes->post('supervision-reports/(:segment)/generate-pdf', 'SupervisionController::generatePdf/$1');
    $routes->post('supervision-reports/(:segment)/duplicate', 'SupervisionController::duplicate/$1');

    // =========================================================================
    // Meeting Summary Reports (סיכום פגישה)
    // =========================================================================
    $routes->get('meeting-summaries', 'MeetingSummaryController::list');
    $routes->post('meeting-summaries', 'MeetingSummaryController::create');
    $routes->get('meeting-summaries/(:segment)', 'MeetingSummaryController::show/$1');
    $routes->get('meeting-summaries/(:segment)/full', 'MeetingSummaryController::getFull/$1');
    $routes->put('meeting-summaries/(:segment)', 'MeetingSummaryController::update/$1');
    $routes->delete('meeting-summaries/(:segment)', 'MeetingSummaryController::delete/$1');
    $routes->post('meeting-summaries/(:segment)/generate-pdf', 'MeetingSummaryController::generatePdf/$1');
    $routes->post('meeting-summaries/(:segment)/duplicate', 'MeetingSummaryController::duplicate/$1');

    // =========================================================================
    // Price quotes (simpleai.pdf chapters 2–4)
    // =========================================================================
    $routes->get('quotes', 'QuotesController::index');
    $routes->post('quotes', 'QuotesController::create');
    $routes->get('quotes/(:segment)', 'QuotesController::show/$1');
    $routes->put('quotes/(:segment)', 'QuotesController::update/$1');
    $routes->delete('quotes/(:segment)', 'QuotesController::delete/$1');
    $routes->post('quotes/(:segment)/duplicate', 'QuotesController::duplicate/$1');
    $routes->put('quotes/(:segment)/drawing', 'QuotesController::saveDrawing/$1');
    $routes->post('quotes/(:segment)/drawing/snapshot', 'QuotesController::saveDrawingSnapshot/$1');
    $routes->post('quotes/(:segment)/drawing/validate', 'QuotesController::validateDrawing/$1');
    $routes->post('quotes/(:segment)/items/generate', 'QuotesController::generateItems/$1');
    $routes->post('quotes/(:segment)/items', 'QuotesController::addItem/$1');
    $routes->put('quotes/(:segment)/items/(:segment)', 'QuotesController::updateItem/$1/$2');
    $routes->delete('quotes/(:segment)/items/(:segment)', 'QuotesController::deleteItem/$1/$2');
    $routes->post('quotes/(:segment)/items/(:segment)/override', 'QuotesController::overrideQty/$1/$2');
    $routes->post('quotes/(:segment)/items/(:segment)/material', 'QuotesController::changeMaterial/$1/$2');
    $routes->post('quotes/(:segment)/items/(:segment)/save-price', 'QuotesController::savePrice/$1/$2');
    $routes->post('quotes/(:segment)/price-list', 'QuotesController::switchPriceList/$1');
    $routes->post('quotes/(:segment)/finalize', 'QuotesController::finalize/$1');
    $routes->post('quotes/(:segment)/share', 'QuotesController::share/$1');
    $routes->post('quotes/(:segment)/send-email', 'QuotesController::sendEmail/$1');
    $routes->post('quotes/(:segment)/pdf', 'QuotesController::generatePdf/$1');
    $routes->get('quotes/(:segment)/pdf', 'QuotesController::viewPdf/$1');
    $routes->get('quotes/(:segment)/excel', 'QuotesController::excel/$1');
    $routes->get('quotes/(:segment)/document', 'QuotesController::document/$1');
    $routes->post('quotes/(:segment)/invoice', 'QuotesController::convertToInvoice/$1');
    $routes->post('quotes/(:segment)/attachments', 'QuotesController::uploadAttachment/$1');
    $routes->get('quotes/(:segment)/attachments/(:segment)', 'QuotesController::viewAttachment/$1/$2');
    $routes->delete('quotes/(:segment)/attachments/(:segment)', 'QuotesController::deleteAttachment/$1/$2');
    $routes->post('quotes/(:segment)/plan-pages', 'QuotesController::planPages/$1');
    $routes->post('quotes/(:segment)/ai-takeoff', 'QuotesController::aiTakeoff/$1');

    // Price lists, materials and prices (screen 3.6)
    $routes->get('quote-element-types', 'PriceListsController::elementTypes');
    $routes->get('price-lists', 'PriceListsController::index');
    $routes->post('price-lists/personal', 'PriceListsController::createPersonal');
    $routes->get('price-lists/(:segment)', 'PriceListsController::show/$1');
    $routes->put('price-lists/(:segment)', 'PriceListsController::update/$1');
    $routes->delete('price-lists/(:segment)', 'PriceListsController::delete/$1');
    $routes->post('price-lists/(:segment)/activate', 'PriceListsController::activate/$1');
    $routes->post('price-lists/(:segment)/items', 'PriceListsController::createItem/$1');
    $routes->put('price-lists/(:segment)/items/(:segment)', 'PriceListsController::updateItem/$1/$2');
    $routes->delete('price-lists/(:segment)/items/(:segment)', 'PriceListsController::deleteItem/$1/$2');

    // Admin: drawing elements and system price lists
    $routes->get('admin/quote-element-types', 'AdminQuotePricingController::elementTypes');
    $routes->post('admin/quote-element-types', 'AdminQuotePricingController::createElementType');
    $routes->put('admin/quote-element-types/(:num)', 'AdminQuotePricingController::updateElementType/$1');
    $routes->delete('admin/quote-element-types/(:num)', 'AdminQuotePricingController::deleteElementType/$1');
    $routes->get('admin/price-lists', 'AdminQuotePricingController::priceLists');
    $routes->post('admin/price-lists', 'AdminQuotePricingController::createPriceList');
    $routes->post('admin/price-lists/(:segment)/default', 'AdminQuotePricingController::setDefault/$1');

    // Customer invoices (screen 3.5) — not the subscription receipts under /invoices
    $routes->get('customer-invoices', 'CustomerInvoicesController::index');
    $routes->post('customer-invoices', 'CustomerInvoicesController::create');
    $routes->get('customer-invoices/(:segment)', 'CustomerInvoicesController::show/$1');
    $routes->put('customer-invoices/(:segment)', 'CustomerInvoicesController::update/$1');
    $routes->delete('customer-invoices/(:segment)', 'CustomerInvoicesController::delete/$1');
    $routes->post('customer-invoices/(:segment)/issue', 'CustomerInvoicesController::issue/$1');
    $routes->post('customer-invoices/(:segment)/paid', 'CustomerInvoicesController::markPaid/$1');
    $routes->post('customer-invoices/(:segment)/cancel', 'CustomerInvoicesController::cancel/$1');
    $routes->post('customer-invoices/(:segment)/share', 'CustomerInvoicesController::share/$1');
    $routes->post('customer-invoices/(:segment)/send-email', 'CustomerInvoicesController::sendEmail/$1');
    $routes->post('customer-invoices/(:segment)/pdf', 'CustomerInvoicesController::generatePdf/$1');
    $routes->get('customer-invoices/(:segment)/document', 'CustomerInvoicesController::document/$1');
});


// App Updates
$routes->get('app-updates/send-new-build', 'AppUpdatesController::sendNewBuild');


// =========================================================================
// PDF Generation Routes
// =========================================================================
// עמוד בדיקה להורדת PDF
$routes->get('pdf/test', '\App\Controllers\Api\PdfController::testPage');

// תצוגה מקדימה בדפדפן (לעיצוב ופיתוח)
$routes->get('pdf/preview/(:segment)', '\App\Controllers\Api\PdfController::preview/$1');

// תצוגה של האדר בלבד (לעיצוב ופיתוח
$routes->get('pdf/header/(:segment)', '\App\Controllers\Api\PdfController::previewHeader/$1');

// תצוגת PDF שנשמר (inline - לא הורדה)
$routes->get('pdf/view/(:segment)', '\App\Controllers\Api\PdfController::view/$1');

// PDF האחרון שהפיק המשתמש המזוהה (Authorization header או token query)
$routes->get('pdf/mine/(:segment)', '\App\Controllers\Api\PdfController::viewMine/$1');

// Snapshot ציבורי שכבר הופק ושויך למשתמש המפיק
$routes->get('pdf/shared/(:segment)', '\App\Controllers\Api\PdfController::viewShared/$1');

// הורדת PDF (attachment - הורדה)
$routes->get('pdf/generate/(:segment)', '\App\Controllers\Api\PdfController::generate/$1');

// יומן עבודה - תצוגה מקדימה והורדה (לבדיקות)
$routes->get('pdf/worklog/preview/(:segment)', '\App\Controllers\Api\PdfController::previewWorkLog/$1');
$routes->get('pdf/worklog/generate/(:segment)', '\App\Controllers\Api\PdfController::generateWorkLogPdf/$1');

// =========================================================================
// Response Reports PDF Routes
// =========================================================================
// תצוגה מקדימה בדפדפן של דוח תגובה
$routes->get('response-reports/preview/(:segment)', '\App\Controllers\Api\ResponseReportController::preview/$1');

// תצוגת PDF שנשמר של דוח תגובה (inline)
$routes->get('response-reports/view/(:segment)', '\App\Controllers\Api\ResponseReportController::view/$1');

// =========================================================================
// Work Log PDF Routes
// =========================================================================
$routes->get('work-logs/view/(:segment)', '\App\Controllers\Api\WorkLogController::viewPdf/$1');

// =========================================================================
// Supervision Report PDF Routes
// =========================================================================
$routes->get('supervision-reports/view/(:segment)', '\App\Controllers\Api\SupervisionController::viewPdf/$1');

// =========================================================================
// Meeting Summary PDF Routes
// =========================================================================
$routes->get('meeting-summaries/view/(:segment)', '\App\Controllers\Api\MeetingSummaryController::viewPdf/$1');

// Webhooks

// CardCom Payment Webhook (external access, no auth required)
$routes->post('payment/cardcom/webhook', 'Api\CardComController::webhook');



// Cron

$routes->get('cron/charge-subscriptions', 'CronController::chargeSubscriptions');
$routes->get('cron/cleanup-deleted', 'CronController::cleanupDeleted');
$routes->get('cron/cleanup-users', 'CronController::cleanupUsers');
$routes->get('cron/cleanup-report-categories', 'CronController::cleanupReportCategories');
$routes->get('cron/cleanup-issues', 'CronController::cleanupIssues');
$routes->get('cron/cleanup-issue-images', 'CronController::cleanupIssueImages');
$routes->get('cron/cleanup-my-categories', 'CronController::cleanupMyCategories');
$routes->get('cron/cleanup-all', 'CronController::cleanupAll');


// כל הבקשות האחרות יחזירו את ה-Vue index.html
$routes->get('(:any)', 'Home::index');

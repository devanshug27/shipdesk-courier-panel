<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use App\Controllers\AuthController;
use App\Controllers\DashboardController;
use App\Controllers\FinanceController;
use App\Controllers\IntegrationController;
use App\Controllers\NdrController;
use App\Controllers\OrderController;
use App\Controllers\ReportController;
use App\Controllers\SettingsController;
use App\Controllers\SetupController;
use App\Controllers\ShipmentController;
use App\Controllers\SystemController;
use App\Controllers\ToolsController;
use App\Core\Request;
use App\Core\Router;
use App\Core\View;

header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

App\Core\DB::autoUpgrade();

$router = new Router();

// ---- public
$router->get('/login', [AuthController::class, 'loginForm'], 'public');
$router->post('/login', [AuthController::class, 'login'], 'public');
$router->post('/logout', [AuthController::class, 'logout']);
$router->get('/account/password', [AuthController::class, 'passwordForm']);
$router->post('/account/password', [AuthController::class, 'password']);
$router->post('/webhook/{courier}', [SystemController::class, 'webhook'], 'webhook');
$router->get('/cron/run', [SystemController::class, 'cron'], 'public');

// ---- dashboard
$router->get('/', [DashboardController::class, 'index']);

// ---- orders (static paths before {id})
$router->get('/orders', [OrderController::class, 'index'], 'orders');
$router->get('/orders/create', [OrderController::class, 'createForm'], 'orders');
$router->post('/orders', [OrderController::class, 'store'], 'orders');
$router->get('/orders/zoho-lookup', [OrderController::class, 'zohoLookup'], 'orders');
$router->get('/orders/import', [OrderController::class, 'importForm'], 'orders');
$router->get('/orders/import/sample', [OrderController::class, 'sample'], 'orders');
$router->post('/orders/import', [OrderController::class, 'import'], 'orders');
$router->get('/orders/{id}', [OrderController::class, 'show'], 'orders');
$router->get('/orders/{id}/edit', [OrderController::class, 'editForm'], 'orders');
$router->post('/orders/{id}/edit', [OrderController::class, 'update'], 'orders');
$router->post('/orders/{id}/book', [OrderController::class, 'book'], 'orders');
$router->post('/orders/{id}/delete', [OrderController::class, 'delete'], 'orders');

// ---- shipments
$router->get('/shipments', [ShipmentController::class, 'index'], 'shipments');
$router->get('/shipments/manifest', [ShipmentController::class, 'manifest'], 'shipments');
$router->post('/shipments/refresh-all', [ShipmentController::class, 'refreshAll'], 'shipments');
$router->get('/shipments/{id}', [ShipmentController::class, 'show'], 'shipments');
$router->get('/shipments/{id}/label', [ShipmentController::class, 'label'], 'shipments');
$router->post('/shipments/{id}/cancel', [ShipmentController::class, 'cancel'], 'shipments');
$router->post('/shipments/{id}/refresh', [ShipmentController::class, 'refresh'], 'shipments');

// ---- NDR + SLA
$router->get('/ndr', [NdrController::class, 'index'], 'ndr');
$router->post('/ndr/{id}/action', [NdrController::class, 'act'], 'ndr');
$router->get('/sla', [NdrController::class, 'sla'], 'ndr');

// ---- tools
$router->get('/tools/rates', [ToolsController::class, 'rates'], 'tools');

// ---- finance
$router->get('/finance/wallet', [FinanceController::class, 'wallet'], 'finance');
$router->post('/finance/wallet/recharge', [FinanceController::class, 'recharge'], 'finance');
$router->get('/finance/cod', [FinanceController::class, 'cod'], 'finance');
$router->get('/finance/cod/export', [FinanceController::class, 'codExport'], 'finance');
$router->post('/finance/cod/{id}/receive', [FinanceController::class, 'codReceive'], 'finance');
$router->get('/finance/weight', [FinanceController::class, 'weight'], 'finance');
$router->post('/finance/weight', [FinanceController::class, 'weightAdd'], 'finance');
$router->post('/finance/weight/{id}', [FinanceController::class, 'weightAct'], 'finance');
$router->get('/finance/audit', [FinanceController::class, 'audit'], 'finance');
$router->post('/finance/audit', [FinanceController::class, 'auditRun'], 'finance');

// ---- setup
$router->get('/setup/couriers', [SetupController::class, 'couriers'], 'setup');
$router->post('/setup/couriers/priorities', [SetupController::class, 'priorities'], 'setup');
$router->get('/setup/couriers/{code}', [SetupController::class, 'courierForm'], 'setup');
$router->post('/setup/couriers/{code}', [SetupController::class, 'courierSave'], 'setup');
$router->get('/setup/integrations/zoho', [IntegrationController::class, 'zoho'], 'setup');
$router->post('/setup/integrations/zoho', [IntegrationController::class, 'zohoSave'], 'setup');
$router->post('/setup/integrations/zoho/test', [IntegrationController::class, 'zohoTest'], 'setup');
$router->get('/setup/ratecards', [SetupController::class, 'rateCards'], 'setup');
$router->post('/setup/ratecards/{code}', [SetupController::class, 'rateCardSave'], 'setup');
$router->get('/setup/rules', [SetupController::class, 'rules'], 'setup');
$router->post('/setup/rules', [SetupController::class, 'ruleAdd'], 'setup');
$router->post('/setup/rules/{id}/toggle', [SetupController::class, 'ruleToggle'], 'setup');
$router->post('/setup/rules/{id}/delete', [SetupController::class, 'ruleDelete'], 'setup');
$router->get('/setup/serviceability', [SetupController::class, 'serviceability'], 'setup');
$router->post('/setup/serviceability/import', [SetupController::class, 'serviceabilityImport'], 'setup');
$router->post('/setup/pincodes/import', [SetupController::class, 'pincodeImport'], 'setup');
$router->post('/setup/blocks', [SetupController::class, 'blockAdd'], 'setup');
$router->post('/setup/blocks/{id}/remove', [SetupController::class, 'blockRemove'], 'setup');
$router->get('/setup/warehouses', [SetupController::class, 'warehouses'], 'setup');
$router->post('/setup/warehouses', [SetupController::class, 'warehouseSave'], 'setup');
$router->post('/setup/warehouses/{id}/default', [SetupController::class, 'warehouseDefault'], 'setup');
$router->post('/setup/warehouses/{id}/toggle', [SetupController::class, 'warehouseToggle'], 'setup');

// ---- reports
$router->get('/reports', [ReportController::class, 'index'], 'reports');
$router->get('/reports/{name}', [ReportController::class, 'download'], 'reports');

// ---- settings (admin only)
$router->get('/settings', [SettingsController::class, 'general'], 'users');
$router->post('/settings', [SettingsController::class, 'saveGeneral'], 'users');
$router->get('/settings/users', [SettingsController::class, 'users'], 'users');
$router->post('/settings/users', [SettingsController::class, 'userAdd'], 'users');
$router->post('/settings/users/{id}', [SettingsController::class, 'userUpdate'], 'users');
$router->get('/settings/activity', [SettingsController::class, 'audit'], 'users');

try {
    $router->dispatch(Request::capture());
} catch (\Throwable $e) {
    http_response_code(500);
    error_log((string) $e);
    $debug = \App\Core\Config::get('APP_DEBUG', '0') === '1';
    echo View::render('layout/error', [
        'code' => 500,
        'message' => $debug ? $e->getMessage() . "\n" . $e->getFile() . ':' . $e->getLine() : 'Something went wrong. Details were saved in storage/logs.',
    ], '');
}

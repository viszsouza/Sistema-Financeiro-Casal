<?php
declare(strict_types=1);
require __DIR__ . '/../src/Core/bootstrap.php';

use App\Core\{Router, Session, Response};
use App\Modules\Auth\AuthController as A;
use App\Modules\Accounts\AccountController as C;
use App\Modules\Categories\CategoryController as K;
use App\Modules\Banking\BankAccountController as B;
use App\Modules\Transactions\TransactionController as T;
use App\Modules\Recurring\RecurringController as R;
use App\Modules\Cards\CardController as CC;
use App\Modules\Purchases\PurchaseController as P;
use App\Modules\Payables\PayablesController as PB;
use App\Modules\Calendar\CalendarController as CAL;
use App\Modules\Dashboard\DashboardController as DB_;
use App\Modules\Planning\PlanningController as PL;
use App\Modules\Investments\InvestmentController as INV;
use App\Modules\Goals\GoalController as G;
use App\Modules\Budgets\BudgetController as BU;
use App\Modules\Debts\DebtController as DE;
use App\Modules\Wealth\NetWorthController as NW;
use App\Modules\Wealth\EmergencyController as EM;
use App\Modules\Notifications\NotificationController as NF;
use App\Modules\Notifications\ActivityController as ACT;
use App\Modules\Insights\InsightsController as INS;
use App\Modules\Reports\ReportController as RP;
use App\Modules\Settings\SettingsController as ST;
use App\Modules\Transactions\AttachmentController as AT;
use App\Modules\Onboarding\OnboardingController as OB;

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
header('Cross-Origin-Opener-Policy: same-origin');
if ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')) header('Strict-Transport-Security: max-age=31536000; includeSubDomains');

Session::start();
$r = new Router();
$pub = ['public' => true]; $adm = ['admin' => true];

// Autenticação
$r->add('GET',  '/api/auth/session',  [A::class, 'session'], $pub);
$r->add('POST', '/api/auth/register', [A::class, 'register'], $pub);
$r->add('POST', '/api/auth/login',    [A::class, 'login'], $pub);
$r->add('POST', '/api/auth/demo',     [A::class, 'demo'], $pub);
$r->add('POST', '/api/auth/logout',   [A::class, 'logout']);
$r->add('POST', '/api/auth/forgot',   [A::class, 'forgot'], $pub);
$r->add('POST', '/api/auth/reset',    [A::class, 'reset'], $pub);
$r->add('POST', '/api/auth/verify',   [A::class, 'verifyEmail'], $pub);
$r->add('POST', '/api/auth/resend-verification', [A::class, 'resendVerification']);
$r->add('POST', '/api/auth/password', [A::class, 'changePassword']);
$r->add('GET',  '/api/profile',       [A::class, 'profile']);
$r->add('PUT',  '/api/profile',       [A::class, 'updateProfile']);

// Conta, membros e convites
$r->add('GET',    '/api/account',              [C::class, 'show']);
$r->add('PUT',    '/api/account',              [C::class, 'update'], $adm);
$r->add('GET',    '/api/members',              [C::class, 'listMembers']);
$r->add('PUT',    '/api/members/{id}/role',    [C::class, 'setRole'], $adm);
$r->add('DELETE', '/api/members/{id}',         [C::class, 'removeMember'], $adm);
$r->add('GET',    '/api/invitations',          [C::class, 'listInvites'], $adm);
$r->add('POST',   '/api/invitations',          [C::class, 'invite'], $adm);
$r->add('DELETE', '/api/invitations/{id}',     [C::class, 'revoke'], $adm);
$r->add('GET',    '/api/invitations/preview',  [C::class, 'previewInvite'], $pub);
$r->add('POST',   '/api/invitations/accept',   [C::class, 'acceptInvite'], $pub);

// Categorias (leitura: todos; edição: administrador)
$r->add('GET',    '/api/categories',                  [K::class, 'index']);
$r->add('POST',   '/api/categories',                  [K::class, 'store'], $adm);
$r->add('PUT',    '/api/categories/{id}',             [K::class, 'update'], $adm);
$r->add('DELETE', '/api/categories/{id}',             [K::class, 'destroy'], $adm);
$r->add('POST',   '/api/categories/{id}/subcategories', [K::class, 'storeSub'], $adm);
$r->add('PUT',    '/api/subcategories/{id}',          [K::class, 'updateSub'], $adm);
$r->add('DELETE', '/api/subcategories/{id}',          [K::class, 'destroySub'], $adm);

// Contas bancárias
$r->add('GET',    '/api/bank-accounts',      [B::class, 'index']);
$r->add('POST',   '/api/bank-accounts',      [B::class, 'store']);
$r->add('PUT',    '/api/bank-accounts/{id}', [B::class, 'update']);
$r->add('DELETE', '/api/bank-accounts/{id}', [B::class, 'destroy']);

// Lançamentos
$r->add('GET',    '/api/transactions',             [T::class, 'index']);
$r->add('POST',   '/api/transactions',             [T::class, 'store']);
$r->add('PUT',    '/api/transactions/{id}',        [T::class, 'update']);
$r->add('POST',   '/api/transactions/{id}/status', [T::class, 'setStatus']);
$r->add('DELETE', '/api/transactions/{id}',        [T::class, 'destroy']);

// Recorrências
$r->add('GET',    '/api/recurring',      [R::class, 'index']);
$r->add('POST',   '/api/recurring',      [R::class, 'store']);
$r->add('PUT',    '/api/recurring/{id}', [R::class, 'update']);
$r->add('DELETE', '/api/recurring/{id}', [R::class, 'destroy']);

// Cartões e faturas
$r->add('GET',    '/api/cards',                       [CC::class, 'index']);
$r->add('POST',   '/api/cards',                       [CC::class, 'store']);
$r->add('PUT',    '/api/cards/{id}',                  [CC::class, 'update']);
$r->add('DELETE', '/api/cards/{id}',                  [CC::class, 'destroy']);
$r->add('GET',    '/api/cards/{id}/invoice',          [CC::class, 'invoice']);
$r->add('POST',   '/api/cards/{id}/invoice/pay',      [CC::class, 'payInvoice']);
$r->add('POST',   '/api/cards/{id}/invoice/undo',     [CC::class, 'undoPayment']);

// Compras parceladas, contas a pagar e calendário
$r->add('POST',   '/api/purchases',        [P::class, 'store']);
$r->add('DELETE', '/api/purchases/{id}',   [P::class, 'destroy']);
$r->add('GET',    '/api/installments',     [P::class, 'index']);
$r->add('GET',    '/api/payables',         [PB::class, 'index']);
$r->add('GET',    '/api/calendar',         [CAL::class, 'index']);

$r->add('GET', '/api/dashboard', [DB_::class, 'index']);
$r->add('GET', '/api/planning',  [PL::class, 'index']);

// Patrimônio: investimentos, metas, orçamento, dívidas, reserva e patrimônio líquido
$r->add('GET',    '/api/investments',                [INV::class, 'index']);
$r->add('POST',   '/api/investments',                [INV::class, 'store']);
$r->add('PUT',    '/api/investments/{id}',           [INV::class, 'update']);
$r->add('DELETE', '/api/investments/{id}',           [INV::class, 'destroy']);
$r->add('POST',   '/api/investments/{id}/aporte',    [INV::class, 'aporte']);
$r->add('POST',   '/api/investments/{id}/resgate',   [INV::class, 'resgate']);
$r->add('POST',   '/api/investments/{id}/valuation', [INV::class, 'valuation']);
$r->add('GET',    '/api/goals',                      [G::class, 'index']);
$r->add('POST',   '/api/goals',                      [G::class, 'store']);
$r->add('PUT',    '/api/goals/{id}',                 [G::class, 'update']);
$r->add('DELETE', '/api/goals/{id}',                 [G::class, 'destroy']);
$r->add('POST',   '/api/goals/{id}/contribute',      [G::class, 'contribute']);
$r->add('GET',    '/api/budgets',                    [BU::class, 'index']);
$r->add('PUT',    '/api/budgets',                    [BU::class, 'save']);
$r->add('POST',   '/api/budgets/copy',               [BU::class, 'copy']);
$r->add('DELETE', '/api/budgets/{id}',               [BU::class, 'destroy']);
$r->add('GET',    '/api/debts',                      [DE::class, 'index']);
$r->add('POST',   '/api/debts',                      [DE::class, 'store']);
$r->add('PUT',    '/api/debts/{id}',                 [DE::class, 'update']);
$r->add('DELETE', '/api/debts/{id}',                 [DE::class, 'destroy']);
$r->add('POST',   '/api/debts/{id}/pay',             [DE::class, 'pay']);
$r->add('POST',   '/api/debts/{id}/undo',            [DE::class, 'undo']);
$r->add('GET',    '/api/emergency-fund',             [EM::class, 'index']);
$r->add('PUT',    '/api/emergency-fund',             [EM::class, 'save']);
$r->add('GET',    '/api/net-worth',                  [NW::class, 'index']);
$r->add('PUT',    '/api/net-worth/other-assets',     [NW::class, 'saveOtherAssets']);

// Relatórios, notificações, atividades, insights, anexos e configurações
$r->add('GET',    '/api/reports',                   [RP::class, 'kinds']);
$r->add('GET',    '/api/reports/{kind}',            [RP::class, 'show']);
$r->add('GET',    '/api/notifications',             [NF::class, 'index']);
$r->add('GET',    '/api/notifications/count',       [NF::class, 'count']);
$r->add('POST',   '/api/notifications/read',        [NF::class, 'read']);
$r->add('GET',    '/api/settings/notifications',    [NF::class, 'prefs']);
$r->add('PUT',    '/api/settings/notifications',    [NF::class, 'savePrefs']);
$r->add('GET',    '/api/activities',                [ACT::class, 'index']);
$r->add('GET',    '/api/audit',                     [ACT::class, 'audit'], $adm);
$r->add('GET',    '/api/insights',                  [INS::class, 'index']);
$r->add('GET',    '/api/transactions/{id}/attachments', [AT::class, 'index']);
$r->add('POST',   '/api/transactions/{id}/attachments', [AT::class, 'store']);
$r->add('GET',    '/api/attachments/{id}',          [AT::class, 'download']);
$r->add('DELETE', '/api/attachments/{id}',          [AT::class, 'destroy']);
$r->add('GET',    '/api/media/user/{id}',           [ST::class, 'mediaUser']);
$r->add('GET',    '/api/media/account',             [ST::class, 'mediaAccount']);
$r->add('POST',   '/api/profile/avatar',            [ST::class, 'setAvatar']);
$r->add('DELETE', '/api/profile/avatar',            [ST::class, 'delAvatar']);
$r->add('POST',   '/api/account/photo',             [ST::class, 'setPhoto'], $adm);
$r->add('DELETE', '/api/account/photo',             [ST::class, 'delPhoto'], $adm);
$r->add('GET',    '/api/settings/security',         [ST::class, 'security']);
$r->add('GET',    '/api/export',                    [ST::class, 'export'], $adm);
$r->add('POST',   '/api/account/delete',            [ST::class, 'deleteAccount'], $adm);

$r->add('GET',  '/api/onboarding',          [OB::class, 'status']);
$r->add('POST', '/api/onboarding',          [OB::class, 'submit'], $adm);
$r->add('POST', '/api/onboarding/skip',     [OB::class, 'skip'], $adm);
$r->add('POST', '/api/onboarding/dismiss',  [OB::class, 'dismiss'], $adm);

$r->dispatch();

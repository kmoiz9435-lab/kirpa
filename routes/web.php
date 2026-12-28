<?php

use App\Http\Controllers\AccountingController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\BrokerCommissionController;
use App\Http\Controllers\BrokerController;
use App\Http\Controllers\BrokerLedgerController;
use App\Http\Controllers\BrokerPaymentController;
use App\Http\Controllers\CashAccountController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\ChequeController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExpenseCategoryController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\OpeningStockController;
use App\Http\Controllers\PartyLedgerController;
use App\Http\Controllers\PartyController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\PurchaseReturnController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\SaleOrderController;
use App\Http\Controllers\SaleReturnController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\StockAdjustmentController;
use App\Http\Controllers\StockCleaningController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\StockTransferController;
use App\Http\Controllers\TodoController;
use App\Http\Controllers\UnitController;
use App\Http\Controllers\WarehouseController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'authenticate'])->name('login.submit');
});

Route::post('/logout', [LoginController::class, 'logout'])->middleware('auth')->name('logout');

Route::middleware('auth')->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('admin.dashboard');

    Route::resource('products', ProductController::class)
        ->only(['index', 'create', 'store', 'edit', 'update', 'destroy']);

    Route::resource('categories', CategoryController::class);
    Route::resource('units', UnitController::class);
    Route::resource('parties', PartyController::class);

    /* Brokers: master registry, commissions, payouts and ledger */
    Route::prefix('brokers')->name('brokers.')->group(function () {
        Route::prefix('commissions')->name('commissions.')->group(function () {
            Route::get('/', [BrokerCommissionController::class, 'index'])->name('index');
            Route::get('create', [BrokerCommissionController::class, 'create'])->name('create');
            Route::post('/', [BrokerCommissionController::class, 'store'])->name('store');
            Route::get('{commission}', [BrokerCommissionController::class, 'show'])->name('show');
            Route::post('{commission}/cancel', [BrokerCommissionController::class, 'cancel'])->name('cancel');
        });

        Route::prefix('payments')->name('payments.')->group(function () {
            Route::get('/', [BrokerPaymentController::class, 'index'])->name('index');
            Route::get('create', [BrokerPaymentController::class, 'create'])->name('create');
            Route::post('/', [BrokerPaymentController::class, 'store'])->name('store');
            Route::get('{payment}', [BrokerPaymentController::class, 'show'])->name('show');
            Route::get('{payment}/print', [BrokerPaymentController::class, 'print'])->name('print');
            Route::post('{payment}/cancel', [BrokerPaymentController::class, 'cancel'])->name('cancel');
        });

        Route::get('{broker}/ledger', [BrokerLedgerController::class, 'show'])->name('ledger.show');
        Route::get('{broker}/statement', [BrokerLedgerController::class, 'statement'])->name('ledger.statement');
        Route::get('{broker}/export', [BrokerLedgerController::class, 'export'])->name('ledger.export');
        Route::get('{broker}/adjust', [BrokerLedgerController::class, 'adjustmentForm'])->name('ledger.adjust');
        Route::post('{broker}/adjust', [BrokerLedgerController::class, 'storeAdjustment'])->name('ledger.adjust.store');
    });
    Route::resource('brokers', BrokerController::class);

    Route::prefix('purchase-orders')->name('purchase-orders.')->group(function () {
        Route::get('/', [PurchaseOrderController::class, 'index'])->name('index');
        Route::get('create', [PurchaseOrderController::class, 'create'])->name('create');
        Route::post('/', [PurchaseOrderController::class, 'store'])->name('store');
        Route::get('{purchaseOrder}', [PurchaseOrderController::class, 'show'])->name('show');
        Route::post('{purchaseOrder}/cancel', [PurchaseOrderController::class, 'cancel'])->name('cancel');
        Route::post('{purchaseOrder}/convert', [PurchaseOrderController::class, 'convert'])->name('convert');
    });

    Route::prefix('sale-orders')->name('sale-orders.')->group(function () {
        Route::get('/', [SaleOrderController::class, 'index'])->name('index');
        Route::get('create', [SaleOrderController::class, 'create'])->name('create');
        Route::post('/', [SaleOrderController::class, 'store'])->name('store');
        Route::get('{saleOrder}', [SaleOrderController::class, 'show'])->name('show');
        Route::post('{saleOrder}/cancel', [SaleOrderController::class, 'cancel'])->name('cancel');
        Route::post('{saleOrder}/convert', [SaleOrderController::class, 'convert'])->name('convert');
    });

    Route::get('purchases/{purchase}/print', [PurchaseController::class, 'print'])->name('purchases.print');
    Route::post('purchases/{purchase}/cancel', [PurchaseController::class, 'cancel'])->name('purchases.cancel');
    Route::resource('purchases', PurchaseController::class)
        ->only(['index', 'create', 'store', 'show', 'edit', 'update']);

    Route::get('sales/{sale}/print', [SaleController::class, 'print'])->name('sales.print');
    Route::post('sales/{sale}/cancel', [SaleController::class, 'cancel'])->name('sales.cancel');
    Route::resource('sales', SaleController::class)
        ->only(['index', 'create', 'store', 'show', 'edit', 'update']);

    /* Sales returns: new documents layered over confirmed sale invoices. */
    Route::prefix('sales-returns')->name('sales-returns.')->group(function () {
        Route::get('/', [SaleReturnController::class, 'index'])->name('index');
        Route::get('create', [SaleReturnController::class, 'create'])->name('create');
        Route::post('/', [SaleReturnController::class, 'store'])->name('store');
        Route::get('invoice/{sale}', [SaleReturnController::class, 'invoiceData'])->name('invoice-data');
        Route::get('{saleReturn}/edit', [SaleReturnController::class, 'edit'])->name('edit');
        Route::put('{saleReturn}', [SaleReturnController::class, 'update'])->name('update');
        Route::post('{saleReturn}/cancel', [SaleReturnController::class, 'cancel'])->name('cancel');
        Route::get('{saleReturn}/print', [SaleReturnController::class, 'print'])->name('print');
        Route::get('{saleReturn}', [SaleReturnController::class, 'show'])->name('show');
    });

    /* Purchase returns: new documents layered over confirmed purchase invoices. */
    Route::prefix('purchase-returns')->name('purchase-returns.')->group(function () {
        Route::get('/', [PurchaseReturnController::class, 'index'])->name('index');
        Route::get('create', [PurchaseReturnController::class, 'create'])->name('create');
        Route::post('/', [PurchaseReturnController::class, 'store'])->name('store');
        Route::get('invoice/{purchase}', [PurchaseReturnController::class, 'invoiceData'])->name('invoice-data');
        Route::get('{purchaseReturn}/edit', [PurchaseReturnController::class, 'edit'])->name('edit');
        Route::put('{purchaseReturn}', [PurchaseReturnController::class, 'update'])->name('update');
        Route::post('{purchaseReturn}/cancel', [PurchaseReturnController::class, 'cancel'])->name('cancel');
        Route::get('{purchaseReturn}/print', [PurchaseReturnController::class, 'print'])->name('print');
        Route::get('{purchaseReturn}', [PurchaseReturnController::class, 'show'])->name('show');
    });

    Route::prefix('payments')->name('payments.')->group(function () {
        Route::get('/', [PaymentController::class, 'dashboard'])->name('dashboard');
        Route::get('dues', [PaymentController::class, 'dues'])->name('dues');
        Route::get('history', [PaymentController::class, 'history'])->name('history');
        Route::get('receipts/create', [PaymentController::class, 'receiptForm'])->name('receipts.create');
        Route::post('receipts', [PaymentController::class, 'receive'])->name('receipts.store');
        Route::get('outgoing/create', [PaymentController::class, 'paymentForm'])->name('outgoing.create');
        Route::post('outgoing', [PaymentController::class, 'makePayment'])->name('outgoing.store');
        Route::resource('accounts', CashAccountController::class)->except(['show']);
        Route::get('accounts/{account}/ledger', [CashAccountController::class, 'ledger'])->name('accounts.ledger');
        Route::patch('accounts/{account}/toggle', [CashAccountController::class, 'toggle'])->name('accounts.toggle');
    });

    Route::prefix('cheques')->name('cheques.')->group(function () {
        Route::get('/', [ChequeController::class, 'index'])->name('index');
        Route::get('create', [ChequeController::class, 'create'])->name('create');
        Route::post('/', [ChequeController::class, 'store'])->name('store');
        Route::patch('{cheque}/status', [ChequeController::class, 'updateStatus'])->name('status');
        Route::delete('{cheque}', [ChequeController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('ledger')->name('ledger.')->group(function () {
        Route::get('/', [PartyLedgerController::class, 'index'])->name('index');
        Route::get('parties/{party}', [PartyLedgerController::class, 'show'])->name('show');
        Route::get('parties/{party}/statement', [PartyLedgerController::class, 'statement'])->name('statement');
        Route::get('parties/{party}/export', [PartyLedgerController::class, 'export'])->name('export');
        Route::get('parties/{party}/adjust', [PartyLedgerController::class, 'adjustmentForm'])->name('adjust');
        Route::post('parties/{party}/adjust', [PartyLedgerController::class, 'storeAdjustment'])->name('adjust.store');
    });

    Route::prefix('accounting')->name('accounting.')->group(function () {
        Route::get('/', [AccountingController::class, 'dashboard'])->name('dashboard');
        Route::get('chart', [AccountingController::class, 'chartIndex'])->name('chart.index');
        Route::post('chart', [AccountingController::class, 'storeChartAccount'])->name('chart.store');
        Route::patch('chart/{account}', [AccountingController::class, 'updateChartAccount'])->name('chart.update');
        Route::patch('chart/{account}/toggle', [AccountingController::class, 'toggleChartAccount'])->name('chart.toggle');
        Route::get('journals', [AccountingController::class, 'journalsIndex'])->name('journals.index');
        Route::get('journals/create', [AccountingController::class, 'journalForm'])->name('journals.create');
        Route::get('journals/targets', [AccountingController::class, 'searchJournalTargets'])->name('journals.targets');
        Route::post('journals', [AccountingController::class, 'storeJournal'])->name('journals.store');
        Route::get('journals/{journal}', [AccountingController::class, 'journalShow'])->name('journals.show');
        Route::get('general-ledger', [AccountingController::class, 'generalLedger'])->name('general-ledger');
        Route::get('trial-balance', [AccountingController::class, 'trialBalance'])->name('trial-balance');
    });

    Route::prefix('stock')->name('stock.')->group(function () {
        Route::get('/', [StockController::class, 'dashboard'])->name('dashboard');
        Route::get('current', [StockController::class, 'current'])->name('current');
        Route::get('movements', [StockController::class, 'movements'])->name('movements');
        Route::get('valuation', [StockController::class, 'valuation'])->name('valuation');
        Route::get('products/{product}', [StockController::class, 'product'])->name('products.show');
        Route::get('opening', [OpeningStockController::class, 'index'])->name('opening.index');
        Route::post('opening', [OpeningStockController::class, 'store'])->name('opening.store');
        Route::resource('transfers', StockTransferController::class)
            ->only(['index', 'create', 'store', 'show']);
        Route::resource('adjustments', StockAdjustmentController::class)
            ->only(['index', 'create', 'store', 'show']);
        Route::resource('cleanings', StockCleaningController::class)
            ->only(['index', 'create', 'store', 'show', 'edit', 'update']);
    });

    Route::resource('warehouses', WarehouseController::class);

    Route::prefix('reports')->name('reports.')->group(function () {
        Route::get('/', [ReportController::class, 'index'])->name('index');
        Route::get('{report}/export', [ReportController::class, 'export'])->name('export');
        Route::get('{report}/pdf', [ReportController::class, 'pdf'])->name('pdf');
        Route::get('{report}', [ReportController::class, 'show'])->name('show');
    });

    /* --------------------------------------------------------------------------
       Step 12 — Settings & User Permissions
       -------------------------------------------------------------------------- */
    Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
    Route::put('/settings', [SettingsController::class, 'update'])->name('settings.update');

    Route::prefix('users')->name('users.')->group(function () {
        Route::get('/', [UserController::class, 'index'])->name('index');
        Route::get('profile', [UserController::class, 'profile'])->name('profile');
        Route::patch('profile', [UserController::class, 'updateProfile'])->name('profile.update');
        Route::get('create', [UserController::class, 'create'])->name('create');
        Route::post('/', [UserController::class, 'store'])->name('store');
        Route::get('{user}/edit', [UserController::class, 'edit'])->name('edit');
        Route::put('{user}', [UserController::class, 'update'])->name('update');
        Route::patch('{user}/toggle-status', [UserController::class, 'toggleStatus'])->name('toggle-status');
        Route::post('{user}/reset-password', [UserController::class, 'resetPassword'])->name('reset-password');
        Route::delete('{user}', [UserController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('roles')->name('roles.')->group(function () {
        Route::get('/', [RoleController::class, 'index'])->name('index');
        Route::get('create', [RoleController::class, 'create'])->name('create');
        Route::post('/', [RoleController::class, 'store'])->name('store');
        Route::get('{role}/edit', [RoleController::class, 'edit'])->name('edit');
        Route::put('{role}', [RoleController::class, 'update'])->name('update');
        Route::delete('{role}', [RoleController::class, 'destroy'])->name('destroy');
    });

    /* Expense Management + Accounting / Profit & Loss integration */
    Route::prefix('expenses')->name('expenses.')->group(function () {
        Route::get('/', [ExpenseController::class, 'index'])->name('index');
        Route::get('create', [ExpenseController::class, 'create'])->name('create');
        Route::post('/', [ExpenseController::class, 'store'])->name('store');

        Route::get('categories', [ExpenseCategoryController::class, 'index'])->name('categories.index');
        Route::post('categories', [ExpenseCategoryController::class, 'store'])->name('categories.store');
        Route::put('categories/{category}', [ExpenseCategoryController::class, 'update'])->name('categories.update');

        Route::get('{expense}', [ExpenseController::class, 'show'])->name('show');
        Route::get('{expense}/edit', [ExpenseController::class, 'edit'])->name('edit');
        Route::put('{expense}', [ExpenseController::class, 'update'])->name('update');
        Route::post('{expense}/cancel', [ExpenseController::class, 'cancel'])->name('cancel');
        Route::get('{expense}/print', [ExpenseController::class, 'print'])->name('print');
    });

    /* To-Do List */
    Route::prefix('todos')->name('todos.')->group(function () {
        Route::get('/', [TodoController::class, 'index'])->name('index');
        Route::post('/', [TodoController::class, 'store'])->name('store');
        Route::patch('{todo}/toggle', [TodoController::class, 'toggle'])->name('toggle');
        Route::delete('{todo}', [TodoController::class, 'destroy'])->name('destroy');
    });

    Route::redirect('/admin', '/');
    Route::redirect('/dashboard', '/');

    Route::get('/welcome', function () {
        return view('welcome');
    })->name('welcome');
});

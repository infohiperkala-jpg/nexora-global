<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\AccountingController;
use App\Http\Controllers\Admin\SalesInvoiceController;
use App\Http\Controllers\Admin\SupplierInvoiceController;
use App\Http\Controllers\Admin\SupplierInvoicePaymentController;
use App\Http\Controllers\Admin\SupplierStatementController;
use App\Http\Controllers\Admin\BankReconciliationController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\CreditController as AdminCreditController;
use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\SupportTicketController as AdminSupportTicketController;
use App\Http\Controllers\Admin\DocumentArchiveController;
use App\Http\Controllers\Admin\CmsController;
use App\Http\Controllers\Admin\MediaLibraryController;
use App\Http\Controllers\Admin\OrderReturnController as AdminOrderReturnController;
use App\Http\Controllers\CmsPageController;
use App\Http\Controllers\Admin\CategoryAttributeController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\FinanceController as AdminFinanceController;
use App\Http\Controllers\Admin\FulfillmentController as AdminFulfillmentController;
use App\Http\Controllers\Admin\ProductReviewController;
use App\Http\Controllers\Admin\PlatformSettingController;
use App\Http\Controllers\Admin\VendorReviewController;
use App\Http\Controllers\Admin\WorkflowDesignerController;
use App\Http\Controllers\Admin\VersionUpdateController;
use App\Http\Controllers\Admin\ReleaseUploadController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CustomerDocumentController;
use App\Http\Controllers\CreditController;
use App\Http\Controllers\SupportTicketController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PaymentWebhookController;
use App\Http\Controllers\RefundWebhookController;
use App\Http\Controllers\OrderReturnController;
use App\Http\Controllers\StorefrontController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\Admin\LocaleCurrencyController;
use App\Http\Controllers\Vendor\ApplicationController;
use App\Http\Controllers\Vendor\FinanceController as VendorFinanceController;
use App\Http\Controllers\Vendor\FulfillmentController as VendorFulfillmentController;
use App\Http\Controllers\Vendor\ProductController as VendorProductController;
use App\Http\Controllers\Vendor\ProductVariantController;
use App\Http\Controllers\Vendor\WarehouseController;
use App\Http\Controllers\Vendor\WarehouseCycleCountController;
use App\Http\Controllers\Vendor\PurchaseReceivingController;
use Illuminate\Support\Facades\Route;

Route::get('/', [StorefrontController::class, 'index'])->name('home');
Route::get('/products', [CatalogController::class, 'index'])->name('catalog.index');
Route::get('/products/{product}', [CatalogController::class, 'show'])->whereNumber('product')->name('catalog.show');
Route::post('/locale', [LocaleController::class, 'switch'])->name('locale.switch');
Route::post('/webhooks/payments/{paymentMethod:code}', [PaymentWebhookController::class, 'handle'])->name('webhooks.payments.handle');
Route::post('/webhooks/refunds/{paymentMethod:code}', [RefundWebhookController::class, 'handle'])->name('webhooks.refunds.handle');
Route::get('/pages/{slug}', [CmsPageController::class, 'show'])->where('slug', '[a-z0-9-]+')->name('cms.pages.show');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', fn () => view('auth.login'))->name('login');
    Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('/register', [RegisteredUserController::class, 'store'])->name('register.store');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('login.store');
});

Route::middleware('auth')->group(function (): void {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
    Route::get('/account/documents', [CustomerDocumentController::class, 'index'])->name('account.documents.index');
    Route::get('/account/credit', [CreditController::class, 'index'])->name('account.credit.index');
    Route::post('/account/credit/applications', [CreditController::class, 'apply'])->middleware('throttle:3,60')->name('account.credit.applications.store');
    Route::get('/account/credit/contracts/{contract}', [CreditController::class, 'show'])->whereNumber('contract')->name('account.credit.contracts.show');
    Route::post('/account/credit/contracts/{contract}/installments/{installment}/payments', [CreditController::class, 'recordPayment'])->whereNumber('contract')->whereNumber('installment')->middleware('throttle:5,1')->name('account.credit.payments.store');
    Route::get('/account/tickets', [SupportTicketController::class, 'index'])->name('account.tickets.index');
    Route::post('/account/tickets', [SupportTicketController::class, 'store'])->middleware('throttle:5,1')->name('account.tickets.store');
    Route::get('/account/tickets/{ticket}', [SupportTicketController::class, 'show'])->whereNumber('ticket')->name('account.tickets.show');
    Route::post('/account/tickets/{ticket}/reply', [SupportTicketController::class, 'reply'])->whereNumber('ticket')->middleware('throttle:10,1')->name('account.tickets.reply');
    Route::post('/account/tickets/{ticket}/documents', [SupportTicketController::class, 'attachDocument'])->whereNumber('ticket')->middleware('throttle:5,1')->name('account.tickets.documents.store');
    Route::get('/account/documents/{document}/download', [DocumentArchiveController::class, 'customerDownload'])->whereNumber('document')->name('account.documents.download');
    Route::get('/cart', [CartController::class, 'index'])->name('cart.index');
    Route::post('/cart/items', [CartController::class, 'add'])->name('cart.items.add');
    Route::put('/cart/items/{item}', [CartController::class, 'update'])->name('cart.items.update');
    Route::delete('/cart/items/{item}', [CartController::class, 'remove'])->name('cart.items.remove');
    Route::post('/cart/checkout', [CartController::class, 'checkout'])->middleware('throttle:5,1')->name('cart.checkout');
    Route::get('/account/orders', [CartController::class, 'orders'])->name('orders.index');
    Route::get('/account/orders/{order}', [CartController::class, 'showOrder'])->whereNumber('order')->name('orders.show');
    Route::post('/account/orders/{order}/cancel', [CartController::class, 'cancel'])->whereNumber('order')->middleware('throttle:5,1')->name('orders.cancel');
    Route::post('/account/orders/{order}/returns', [OrderReturnController::class, 'store'])->whereNumber('order')->middleware('throttle:5,1')->name('orders.returns.store');
    Route::get('/account/orders/{order}/payment', [PaymentController::class, 'show'])->whereNumber('order')->name('payments.show');
    Route::post('/account/orders/{order}/payment-attempts', [PaymentController::class, 'create'])->whereNumber('order')->middleware('throttle:5,1')->name('payments.create');
    Route::get('/me', function () {
        $user = request()->user();

        return response()->json([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'roles' => $user->roles()->pluck('slug'),
        ]);
    })->name('me');

    Route::post('/vendor/apply', [ApplicationController::class, 'store'])
        ->middleware('throttle:3,60')
        ->name('vendor.apply');
});

Route::prefix('vendor')->name('vendor.')->middleware(['auth', 'role:vendor'])->group(function (): void {
    Route::resource('products', VendorProductController::class)->except(['show']);
    Route::get('/products/{product}/variants', [ProductVariantController::class, 'index'])->whereNumber('product')->name('products.variants.index');
    Route::post('/products/{product}/variants', [ProductVariantController::class, 'store'])->whereNumber('product')->name('products.variants.store');
    Route::put('/products/{product}/variants/{variant}', [ProductVariantController::class, 'update'])->whereNumber('product')->whereNumber('variant')->name('products.variants.update');
    Route::get('/warehouses', [WarehouseController::class, 'index'])->name('warehouses.index');
    Route::get('/purchasing', [PurchaseReceivingController::class, 'index'])->name('purchasing.index');
    Route::post('/purchasing/suppliers', [PurchaseReceivingController::class, 'storeSupplier'])->name('purchasing.suppliers.store');
    Route::post('/purchasing/orders', [PurchaseReceivingController::class, 'storeOrder'])->name('purchasing.orders.store');
    Route::post('/purchasing/orders/{order}/approve', [PurchaseReceivingController::class, 'approve'])->whereNumber('order')->name('purchasing.orders.approve');
    Route::post('/purchasing/receipts', [PurchaseReceivingController::class, 'storeReceipt'])->name('purchasing.receipts.store');
    Route::post('/purchasing/receipts/{receipt}/post', [PurchaseReceivingController::class, 'postReceipt'])->whereNumber('receipt')->name('purchasing.receipts.post');
    Route::post('/purchasing/supplier-invoices', [PurchaseReceivingController::class, 'storeSupplierInvoice'])->name('purchasing.supplier-invoices.store');
    Route::get('/warehouses/cycle-counts', [WarehouseCycleCountController::class, 'index'])->name('warehouses.cycle-counts.index');
    Route::post('/warehouses/cycle-counts', [WarehouseCycleCountController::class, 'store'])->name('warehouses.cycle-counts.store');
    Route::post('/warehouses/cycle-counts/{count}/lines', [WarehouseCycleCountController::class, 'addLine'])->whereNumber('count')->name('warehouses.cycle-counts.lines.store');
    Route::post('/warehouses/cycle-counts/{count}/complete', [WarehouseCycleCountController::class, 'complete'])->whereNumber('count')->name('warehouses.cycle-counts.complete');
    Route::post('/warehouses', [WarehouseController::class, 'store'])->name('warehouses.store');
    Route::post('/warehouses/stock', [WarehouseController::class, 'setStock'])->name('warehouses.stock');
    Route::post('/warehouses/transfers', [WarehouseController::class, 'createTransfer'])->name('warehouses.transfers.store');
    Route::post('/warehouses/transfers/{transfer}/dispatch', [WarehouseController::class, 'dispatch'])->whereNumber('transfer')->name('warehouses.transfers.dispatch');
    Route::post('/warehouses/transfers/{transfer}/receive', [WarehouseController::class, 'receive'])->whereNumber('transfer')->name('warehouses.transfers.receive');
    Route::get('/finance', [VendorFinanceController::class, 'index'])->name('finance.index');
    Route::post('/finance/withdrawals', [VendorFinanceController::class, 'requestWithdrawal'])->middleware('throttle:5,1')->name('finance.withdrawals.store');
    Route::get('/fulfillments', [VendorFulfillmentController::class, 'index'])->name('fulfillments.index');
    Route::post('/fulfillments/{fulfillment}/ship', [VendorFulfillmentController::class, 'ship'])->middleware('throttle:10,1')->name('fulfillments.ship');
});

Route::prefix('admin')->name('admin.')->middleware(['auth', 'role:super-admin'])->group(function (): void {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/version-updates', [VersionUpdateController::class, 'index'])->name('version-updates.index');
    Route::post('/version-updates/uploads', [ReleaseUploadController::class, 'start'])->middleware('throttle:5,1')->name('version-updates.uploads.start');
    Route::get('/version-updates/uploads/{upload}', [ReleaseUploadController::class, 'status'])->name('version-updates.uploads.status');
    Route::post('/version-updates/uploads/{upload}/chunks/{index}', [ReleaseUploadController::class, 'chunk'])->whereNumber('index')->middleware('throttle:3000,1')->name('version-updates.uploads.chunks.store');
    Route::post('/version-updates/uploads/{upload}/complete', [ReleaseUploadController::class, 'complete'])->middleware('throttle:5,1')->name('version-updates.uploads.complete');
    Route::post('/version-updates/uploads/{upload}/extract', [ReleaseUploadController::class, 'extract'])->middleware('throttle:2,1')->name('version-updates.uploads.extract');
    Route::post('/version-updates/uploads/{upload}/preview', [ReleaseUploadController::class, 'preview'])->middleware('throttle:10,1')->name('version-updates.uploads.preview');
    Route::post('/version-updates/uploads/{upload}/plans', [ReleaseUploadController::class, 'createPlan'])->middleware('throttle:5,1')->name('version-updates.uploads.plans.store');
    Route::post('/version-updates/plans/{plan}/revalidate', [ReleaseUploadController::class, 'revalidatePlan'])->middleware('throttle:10,1')->name('version-updates.plans.revalidate');
    Route::post('/version-updates/plans/{plan}/backup', [ReleaseUploadController::class, 'createBackup'])->middleware('throttle:2,1')->name('version-updates.plans.backup');
    Route::post('/version-updates/plans/{plan}/database-backup', [ReleaseUploadController::class, 'createDatabaseBackup'])->middleware('throttle:1,5')->name('version-updates.plans.database-backup');
    Route::delete('/version-updates/uploads/{upload}', [ReleaseUploadController::class, 'abort'])->middleware('throttle:5,1')->name('version-updates.uploads.abort');
    Route::get('/finance', [AdminFinanceController::class, 'index'])->name('finance.index');
    Route::get('/credit', [AdminCreditController::class, 'index'])->name('credit.index');
    Route::post('/credit/products', [AdminCreditController::class, 'storeProduct'])->name('credit.products.store');
    Route::post('/credit/products/{product}/toggle', [AdminCreditController::class, 'toggleProduct'])->whereNumber('product')->name('credit.products.toggle');
    Route::get('/credit/applications/{application}', [AdminCreditController::class, 'showApplication'])->whereNumber('application')->name('credit.applications.show');
    Route::post('/credit/applications/{application}/approve', [AdminCreditController::class, 'approve'])->whereNumber('application')->name('credit.applications.approve');
    Route::post('/credit/applications/{application}/reject', [AdminCreditController::class, 'reject'])->whereNumber('application')->name('credit.applications.reject');
    Route::get('/credit/contracts/{contract}', [AdminCreditController::class, 'showContract'])->whereNumber('contract')->name('credit.contracts.show');
    Route::post('/credit/contracts/{contract}/disbursements', [AdminCreditController::class, 'recordDisbursement'])->whereNumber('contract')->name('credit.disbursements.store');
    Route::post('/credit/transactions/{transaction}/verify', [AdminCreditController::class, 'verifyTransaction'])->whereNumber('transaction')->middleware('throttle:10,1')->name('credit.transactions.verify');
    Route::post('/credit/transactions/{transaction}/reject', [AdminCreditController::class, 'rejectTransaction'])->whereNumber('transaction')->name('credit.transactions.reject');
    Route::get('/tickets', [AdminSupportTicketController::class, 'index'])->name('tickets.index');
    Route::get('/tickets/{ticket}', [AdminSupportTicketController::class, 'show'])->whereNumber('ticket')->name('tickets.show');
    Route::post('/tickets/{ticket}/reply', [AdminSupportTicketController::class, 'reply'])->name('tickets.reply');
    Route::put('/tickets/{ticket}/status', [AdminSupportTicketController::class, 'updateStatus'])->name('tickets.status');
    Route::get('/customers', [CustomerController::class, 'index'])->name('customers.index');
    Route::get('/orders/{order}', [AdminOrderController::class, 'show'])->whereNumber('order')->name('orders.show');
    Route::get('/customers/{customer}', [CustomerController::class, 'show'])->whereNumber('customer')->name('customers.show');
    Route::post('/customers/{customer}/folders', [DocumentArchiveController::class, 'createCustomerFolder'])->name('customers.folders.store');
    Route::get('/documents', [DocumentArchiveController::class, 'index'])->name('documents.index');
    Route::post('/documents', [DocumentArchiveController::class, 'store'])->name('documents.store');
    Route::get('/documents/{document}/download', [DocumentArchiveController::class, 'download'])->name('documents.download');
    Route::delete('/documents/{document}', [DocumentArchiveController::class, 'destroy'])->name('documents.destroy');
    Route::get('/supplier-invoices', [SupplierInvoiceController::class, 'index'])->name('supplier-invoices.index');
    Route::post('/supplier-invoices/{invoice}/match', [SupplierInvoiceController::class, 'match'])->whereNumber('invoice')->name('supplier-invoices.match');
    Route::post('/supplier-invoices/{invoice}/post', [SupplierInvoiceController::class, 'post'])->whereNumber('invoice')->name('supplier-invoices.post');
    Route::get('/supplier-payments', [SupplierInvoicePaymentController::class, 'index'])->name('supplier-payments.index');
    Route::post('/supplier-payments', [SupplierInvoicePaymentController::class, 'store'])->middleware('throttle:10,1')->name('supplier-payments.store');
    Route::post('/supplier-payments/{payment}/remittance', [SupplierInvoicePaymentController::class, 'uploadRemittance'])->whereNumber('payment')->middleware('throttle:10,1')->name('supplier-payments.remittance.store');
    Route::get('/supplier-statements', [SupplierStatementController::class, 'index'])->name('supplier-statements.index');
    Route::post('/supplier-statements', [SupplierStatementController::class, 'store'])->middleware('throttle:10,1')->name('supplier-statements.store');
    Route::post('/supplier-statements/import-csv', [SupplierStatementController::class, 'importCsv'])->middleware('throttle:5,1')->name('supplier-statements.import-csv');
    Route::get('/supplier-statements/{statement}/source', [SupplierStatementController::class, 'downloadSource'])->whereNumber('statement')->name('supplier-statements.source');
    Route::post('/supplier-statements/{statement}/lines', [SupplierStatementController::class, 'addLine'])->whereNumber('statement')->name('supplier-statements.lines.store');
    Route::post('/supplier-statement-lines/{line}/match', [SupplierStatementController::class, 'matchLine'])->whereNumber('line')->name('supplier-statement-lines.match');
    Route::post('/supplier-statements/{statement}/complete', [SupplierStatementController::class, 'complete'])->whereNumber('statement')->name('supplier-statements.complete');
    Route::get('/invoices', [SalesInvoiceController::class, 'index'])->name('invoices.index');
    Route::post('/invoices/profiles', [SalesInvoiceController::class, 'saveProfile'])->name('invoices.profiles.store');
    Route::post('/invoices', [SalesInvoiceController::class, 'store'])->name('invoices.store');
    Route::post('/invoices/{invoice}/issue', [SalesInvoiceController::class, 'issue'])->whereNumber('invoice')->name('invoices.issue');
    Route::post('/invoices/{invoice}/void', [SalesInvoiceController::class, 'void'])->whereNumber('invoice')->name('invoices.void');
    Route::get('/accounting', [AccountingController::class, 'index'])->name('accounting.index');
    Route::get('/accounting/bank-reconciliations', [BankReconciliationController::class, 'index'])->name('accounting.bank-reconciliations.index');
    Route::post('/accounting/bank-accounts', [BankReconciliationController::class, 'storeBankAccount'])->name('accounting.bank-accounts.store');
    Route::post('/accounting/bank-reconciliations', [BankReconciliationController::class, 'storeReconciliation'])->name('accounting.bank-reconciliations.store');
    Route::post('/accounting/bank-reconciliations/{reconciliation}/lines', [BankReconciliationController::class, 'storeStatementLine'])->whereNumber('reconciliation')->name('accounting.bank-reconciliations.lines.store');
    Route::post('/accounting/bank-reconciliations/{reconciliation}/import', [BankReconciliationController::class, 'importStatement'])->whereNumber('reconciliation')->name('accounting.bank-reconciliations.import');
    Route::post('/accounting/bank-statement-lines/{line}/match', [BankReconciliationController::class, 'matchStatementLine'])->whereNumber('line')->name('accounting.bank-statement-lines.match');
    Route::post('/accounting/bank-reconciliations/{reconciliation}/complete', [BankReconciliationController::class, 'complete'])->whereNumber('reconciliation')->name('accounting.bank-reconciliations.complete');
    Route::get('/accounting/financial-statements', [AccountingController::class, 'financialStatements'])->name('accounting.financial-statements');
    Route::get('/accounting/cash-flow', [AccountingController::class, 'cashFlow'])->name('accounting.cash-flow');
    Route::post('/accounting/cash-flow-mappings', [AccountingController::class, 'storeCashFlowMapping'])->name('accounting.cash-flow-mappings.store');
    Route::get('/accounting/general-ledger', [AccountingController::class, 'generalLedger'])->name('accounting.general-ledger');
    Route::get('/accounting/subsidiary-ledger', [AccountingController::class, 'subsidiaryLedger'])->name('accounting.subsidiary-ledger');
    Route::post('/accounting/accounts', [AccountingController::class, 'storeAccount'])->name('accounting.accounts.store');
    Route::post('/accounting/inventory-account-mappings', [AccountingController::class, 'storeInventoryAccountMapping'])->name('accounting.inventory-account-mappings.store');
    Route::post('/accounting/supplier-invoice-account-mappings', [AccountingController::class, 'storeSupplierInvoiceAccountMapping'])->name('accounting.supplier-invoice-account-mappings.store');
    Route::post('/accounting/fiscal-years', [AccountingController::class, 'storeFiscalYear'])->name('accounting.fiscal-years.store');
    Route::post('/accounting/periods/{period}/close', [AccountingController::class, 'closePeriod'])->whereNumber('period')->name('accounting.periods.close');
    Route::post('/accounting/fiscal-years/{year}/close', [AccountingController::class, 'closeFiscalYear'])->whereNumber('year')->name('accounting.fiscal-years.close');
    Route::post('/accounting/fiscal-years/{year}/opening-balances', [AccountingController::class, 'createOpeningBalances'])->whereNumber('year')->name('accounting.fiscal-years.opening-balances');
    Route::post('/accounting/journals', [AccountingController::class, 'storeJournal'])->name('accounting.journals.store');
    Route::post('/accounting/journals/{journal}/post', [AccountingController::class, 'postJournal'])->name('accounting.journals.post');
    Route::get('/fulfillments', [AdminFulfillmentController::class, 'index'])->name('fulfillments.index');
    Route::get('/workflows', [WorkflowDesignerController::class, 'index'])->name('workflows.index');
    Route::post('/workflows', [WorkflowDesignerController::class, 'storeWorkflow'])->name('workflows.store');
    Route::post('/workflows/{workflow}/statuses', [WorkflowDesignerController::class, 'storeStatus'])->name('workflows.statuses.store');
    Route::put('/workflows/{workflow}/statuses/{status}', [WorkflowDesignerController::class, 'updateStatus'])->name('workflows.statuses.update');
    Route::post('/workflows/{workflow}/transitions', [WorkflowDesignerController::class, 'storeTransition'])->name('workflows.transitions.store');
    Route::post('/workflows/{workflow}/transitions/{transition}/toggle', [WorkflowDesignerController::class, 'toggleTransition'])->name('workflows.transitions.toggle');
    Route::post('/workflows/{workflow}/toggle', [WorkflowDesignerController::class, 'toggleWorkflow'])->name('workflows.toggle');
    Route::get('/returns', [AdminOrderReturnController::class, 'index'])->name('returns.index');
    Route::post('/returns/{returnRequest}/review', [AdminOrderReturnController::class, 'review'])->name('returns.review');
    Route::post('/returns/{returnRequest}/received', [AdminOrderReturnController::class, 'received'])->name('returns.received');
    Route::post('/returns/{returnRequest}/refund-pending', [AdminOrderReturnController::class, 'queueRefund'])->name('returns.refund-pending');
    Route::post('/returns/{returnRequest}/refund-attempts', [AdminOrderReturnController::class, 'initiateRefund'])->middleware('throttle:5,1')->name('returns.refund-attempts.store');
    Route::post('/refund-attempts/{refundAttempt}/account', [AdminOrderReturnController::class, 'accountRefund'])->middleware('throttle:10,1')->name('returns.refund-attempts.account');
    Route::post('/fulfillments/{fulfillment}/delivered', [AdminFulfillmentController::class, 'confirmDelivered'])->middleware('throttle:10,1')->name('fulfillments.delivered');
    Route::post('/finance/commissions', [AdminFinanceController::class, 'saveCommission'])->name('finance.commissions.store');
    Route::post('/finance/withdrawals/{withdrawal}/review', [AdminFinanceController::class, 'reviewWithdrawal'])->name('finance.withdrawals.review');
    Route::post('/finance/withdrawals/{withdrawal}/paid', [AdminFinanceController::class, 'markWithdrawalPaid'])->name('finance.withdrawals.paid');
    Route::get('/settings', [PlatformSettingController::class, 'index'])->name('settings.index');
    Route::post('/settings', [PlatformSettingController::class, 'store'])->name('settings.store');
    Route::put('/settings/{setting}', [PlatformSettingController::class, 'update'])->name('settings.update');
    Route::get('/media', [MediaLibraryController::class, 'index'])->name('media.index');
    Route::post('/media', [MediaLibraryController::class, 'store'])->name('media.store');
    Route::put('/media/{media}', [MediaLibraryController::class, 'update'])->name('media.update');
    Route::delete('/media/{media}', [MediaLibraryController::class, 'destroy'])->name('media.destroy');
    Route::get('/content-studio', [CmsController::class, 'index'])->name('cms.index');
    Route::post('/content/pages', [CmsController::class, 'storePage'])->name('cms.pages.store');
    Route::put('/content/pages/{page}', [CmsController::class, 'updatePage'])->name('cms.pages.update');
    Route::post('/content/banners', [CmsController::class, 'storeBanner'])->name('cms.banners.store');
    Route::put('/content/banners/{banner}', [CmsController::class, 'updateBanner'])->name('cms.banners.update');
    Route::post('/content/menus', [CmsController::class, 'storeMenuItem'])->name('cms.menus.store');
    Route::put('/content/menus/{menuItem}', [CmsController::class, 'updateMenuItem'])->name('cms.menus.update');
    Route::get('/locales-currencies', [LocaleCurrencyController::class, 'index'])->name('locales-currencies.index');
    Route::post('/locales', [LocaleCurrencyController::class, 'storeLocale'])->name('locales.store');
    Route::put('/locales/{locale}', [LocaleCurrencyController::class, 'updateLocale'])->name('locales.update');
    Route::post('/currencies', [LocaleCurrencyController::class, 'storeCurrency'])->name('currencies.store');
    Route::put('/currencies/{currency}', [LocaleCurrencyController::class, 'updateCurrency'])->name('currencies.update');
    Route::post('/vendors/{vendor}/approve', [VendorReviewController::class, 'approve'])
        ->name('vendors.approve');
    Route::post('/vendors/{vendor}/reject', [VendorReviewController::class, 'reject'])
        ->name('vendors.reject');
    Route::get('/products', [ProductReviewController::class, 'index'])->name('products.index');
    Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
    Route::post('/categories', [CategoryController::class, 'store'])->name('categories.store');
    Route::put('/categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
    Route::delete('/categories/{category}', [CategoryController::class, 'destroy'])->name('categories.destroy');
    Route::get('/categories/{category}/attributes', [CategoryAttributeController::class, 'index'])->name('categories.attributes.index');
    Route::post('/categories/{category}/attributes', [CategoryAttributeController::class, 'store'])->name('categories.attributes.store');
    Route::put('/categories/{category}/attributes/{attribute}', [CategoryAttributeController::class, 'update'])->name('categories.attributes.update');
    Route::delete('/categories/{category}/attributes/{attribute}', [CategoryAttributeController::class, 'destroy'])->name('categories.attributes.destroy');
    Route::post('/products/{product}/approve', [ProductReviewController::class, 'approve'])->name('products.approve');
    Route::post('/products/{product}/reject', [ProductReviewController::class, 'reject'])->name('products.reject');
});

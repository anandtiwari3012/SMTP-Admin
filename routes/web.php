<?php

use App\Http\Controllers\Admin\ActivationKeyController;
use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\Admin\ApiLogController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\LicenseController;
use App\Http\Controllers\Admin\PlanController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\SubscriptionController;
use App\Http\Controllers\Admin\TransactionController;
use App\Http\Controllers\Admin\WebsiteController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\PaymentReturnController;
use Illuminate\Support\Facades\Route;

Route::pattern('customer', '[0-9]+');
Route::pattern('license', '[0-9]+');
Route::pattern('activation', '[0-9]+');
Route::pattern('product', '[0-9]+');
Route::pattern('plan', '[0-9]+');
Route::pattern('subscription', '[0-9]+');
Route::pattern('transaction', '[0-9]+');
Route::pattern('user', '[0-9]+');

Route::redirect('/', '/admin');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:20,1')->name('login.attempt');
});

Route::post('/logout', [LoginController::class, 'logout'])->middleware('auth')->name('logout');

Route::middleware('throttle:30,1')->group(function () {
    Route::get('/payments/stripe/{reference}/success', [PaymentReturnController::class, 'stripeSuccess'])->name('payments.stripe.success');
    Route::get('/payments/stripe/{reference}/cancel', [PaymentReturnController::class, 'stripeCancel'])->name('payments.stripe.cancel');
    Route::get('/payments/paypal/{reference}/return', [PaymentReturnController::class, 'paypalReturn'])->name('payments.paypal.return');
    Route::get('/payments/paypal/{reference}/cancel', [PaymentReturnController::class, 'paypalCancel'])->name('payments.paypal.cancel');
});

Route::prefix('admin')->name('admin.')->middleware(['auth', 'role'])->group(function () {
    // Read access for every role, including read-only admins.
    Route::middleware('role:super_admin,license_manager,support_manager,read_only')->group(function () {
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/customers', [CustomerController::class, 'index'])->name('customers.index');
        Route::get('/customers/{customer}', [CustomerController::class, 'show'])->name('customers.show');
        Route::get('/licenses', [LicenseController::class, 'index'])->name('licenses.index');
        Route::get('/licenses/{license}', [LicenseController::class, 'show'])->name('licenses.show');
        Route::get('/activation-keys', [ActivationKeyController::class, 'index'])->name('activation-keys.index');
        Route::get('/websites', [WebsiteController::class, 'index'])->name('websites.index');
        Route::get('/websites/{activation}', [WebsiteController::class, 'show'])->name('websites.show');
        Route::get('/products', [ProductController::class, 'index'])->name('products.index');
        Route::get('/plans', [PlanController::class, 'index'])->name('plans.index');
        Route::get('/subscriptions', [SubscriptionController::class, 'index'])->name('subscriptions.index');
        Route::get('/subscriptions/{subscription}', [SubscriptionController::class, 'show'])->name('subscriptions.show');
        Route::get('/transactions', [TransactionController::class, 'index'])->name('transactions.index');
        Route::get('/transactions/{transaction}', [TransactionController::class, 'show'])->name('transactions.show');
        Route::get('/api-logs', [ApiLogController::class, 'index'])->name('api-logs.index');
        Route::get('/activity-logs', [ActivityLogController::class, 'index'])->name('activity-logs.index');
    });

    // Customer support actions (also available to support managers).
    Route::middleware('role:super_admin,license_manager,support_manager')->group(function () {
        Route::get('/customers/create', [CustomerController::class, 'create'])->name('customers.create');
        Route::post('/customers', [CustomerController::class, 'store'])->name('customers.store');
        Route::get('/customers/{customer}/edit', [CustomerController::class, 'edit'])->name('customers.edit');
        Route::put('/customers/{customer}', [CustomerController::class, 'update'])->name('customers.update');
        Route::post('/customers/{customer}/suspend', [CustomerController::class, 'suspend'])->name('customers.suspend');
        Route::post('/customers/{customer}/restore', [CustomerController::class, 'restore'])->name('customers.restore');
        Route::post('/customers/{customer}/archive', [CustomerController::class, 'archive'])->name('customers.archive');

        Route::post('/websites/{activation}/deactivate', [WebsiteController::class, 'deactivate'])->name('websites.deactivate');
        Route::post('/websites/{activation}/remove', [WebsiteController::class, 'remove'])->name('websites.remove');
        Route::post('/websites/{activation}/block', [WebsiteController::class, 'block'])->name('websites.block');
        Route::post('/websites/{activation}/unblock', [WebsiteController::class, 'unblock'])->name('websites.unblock');
        Route::post('/websites/{activation}/reassign', [WebsiteController::class, 'reassign'])->name('websites.reassign');
        Route::post('/websites/{activation}/notes', [WebsiteController::class, 'notes'])->name('websites.notes');
        Route::post('/websites/bulk-remove', [WebsiteController::class, 'bulkRemove'])->name('websites.bulk-remove');
    });

    // License, product, plan and billing administration.
    Route::middleware('role:super_admin,license_manager')->group(function () {
        Route::delete('/customers/{customer}', [CustomerController::class, 'destroy'])->name('customers.destroy');

        Route::get('/licenses/create', [LicenseController::class, 'create'])->name('licenses.create');
        Route::post('/licenses', [LicenseController::class, 'store'])->name('licenses.store');
        Route::get('/licenses/{license}/edit', [LicenseController::class, 'edit'])->name('licenses.edit');
        Route::put('/licenses/{license}', [LicenseController::class, 'update'])->name('licenses.update');
        Route::delete('/licenses/{license}', [LicenseController::class, 'destroy'])->name('licenses.destroy');
        Route::post('/licenses/{license}/suspend', [LicenseController::class, 'suspend'])->name('licenses.suspend');
        Route::post('/licenses/{license}/reactivate', [LicenseController::class, 'reactivate'])->name('licenses.reactivate');
        Route::post('/licenses/{license}/revoke', [LicenseController::class, 'revoke'])->name('licenses.revoke');
        Route::post('/licenses/{license}/extend', [LicenseController::class, 'extend'])->name('licenses.extend');
        Route::post('/licenses/{license}/renew', [LicenseController::class, 'renew'])->name('licenses.renew');
        Route::post('/licenses/{license}/email-key', [LicenseController::class, 'emailKey'])->name('licenses.email-key');
        Route::post('/licenses/{license}/change-plan', [LicenseController::class, 'changePlan'])->name('licenses.change-plan');
        Route::post('/licenses/{license}/activate-site', [LicenseController::class, 'activateSite'])->name('licenses.activate-site');

        Route::post('/activation-keys', [ActivationKeyController::class, 'generate'])->name('activation-keys.generate');

        Route::get('/products/create', [ProductController::class, 'create'])->name('products.create');
        Route::post('/products', [ProductController::class, 'store'])->name('products.store');
        Route::get('/products/{product}/edit', [ProductController::class, 'edit'])->name('products.edit');
        Route::put('/products/{product}', [ProductController::class, 'update'])->name('products.update');
        Route::delete('/products/{product}', [ProductController::class, 'destroy'])->name('products.destroy');

        Route::get('/plans/create', [PlanController::class, 'create'])->name('plans.create');
        Route::post('/plans', [PlanController::class, 'store'])->name('plans.store');
        Route::get('/plans/{plan}/edit', [PlanController::class, 'edit'])->name('plans.edit');
        Route::put('/plans/{plan}', [PlanController::class, 'update'])->name('plans.update');
        Route::delete('/plans/{plan}', [PlanController::class, 'destroy'])->name('plans.destroy');

        Route::post('/subscriptions', [SubscriptionController::class, 'store'])->name('subscriptions.store');
        Route::post('/subscriptions/{subscription}/extend', [SubscriptionController::class, 'extend'])->name('subscriptions.extend');
        Route::post('/subscriptions/{subscription}/cancel', [SubscriptionController::class, 'cancel'])->name('subscriptions.cancel');
        Route::post('/subscriptions/{subscription}/suspend', [SubscriptionController::class, 'suspend'])->name('subscriptions.suspend');
        Route::post('/subscriptions/{subscription}/reactivate', [SubscriptionController::class, 'reactivate'])->name('subscriptions.reactivate');
        Route::post('/subscriptions/{subscription}/change-plan', [SubscriptionController::class, 'changePlan'])->name('subscriptions.change-plan');

        Route::post('/transactions/record', [TransactionController::class, 'record'])->name('transactions.record');
        Route::post('/transactions/{transaction}/mark-paid', [TransactionController::class, 'markPaid'])->name('transactions.mark-paid');
        Route::post('/transactions/{transaction}/refund', [TransactionController::class, 'refund'])->name('transactions.refund');
    });

    // Super admin only.
    Route::middleware('role:super_admin')->group(function () {
        Route::get('/settings', [SettingController::class, 'index'])->name('settings.index');
        Route::put('/settings', [SettingController::class, 'update'])->name('settings.update');
        Route::post('/settings/test-email', [SettingController::class, 'testEmail'])->name('settings.test-email');

        Route::get('/users', [AdminUserController::class, 'index'])->name('users.index');
        Route::get('/users/create', [AdminUserController::class, 'create'])->name('users.create');
        Route::post('/users', [AdminUserController::class, 'store'])->name('users.store');
        Route::get('/users/{user}/edit', [AdminUserController::class, 'edit'])->name('users.edit');
        Route::put('/users/{user}', [AdminUserController::class, 'update'])->name('users.update');
        Route::delete('/users/{user}', [AdminUserController::class, 'destroy'])->name('users.destroy');
    });
});

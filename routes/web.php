<?php

use App\Http\Controllers\TelegramWebhookController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::livewire('/login', 'pages::login')->middleware('guest')->name('login');

Route::post('/telegram/webhook', TelegramWebhookController::class);

Route::middleware('auth')->group(function () {
    Route::livewire('/', 'pages::dashboard')->name('dashboard');
    Route::livewire('/cashier', 'pages::cashier')->name('cashier');
    Route::livewire('/sales', 'pages::sales')->name('sales');
    Route::livewire('/sales/{sale}', 'pages::receipt')->name('sales.show');
    Route::livewire('/pre-orders', 'pages::pre-orders')->name('pre-orders');
    Route::livewire('/pre-orders/{preOrder}', 'pages::pre-order-slip')->name('pre-orders.show');
    Route::livewire('/customers', 'pages::customers')->name('customers');
    Route::livewire('/customers/{customer}', 'pages::customer')->name('customers.show');
    Route::livewire('/products', 'pages::products')->name('products');
    Route::livewire('/options', 'pages::options')->name('options');

    Route::post('/logout', function () {
        Auth::logout();
        session()->invalidate();
        session()->regenerateToken();

        return redirect()->route('login');
    })->name('logout');
});

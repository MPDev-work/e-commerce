<?php

use App\Http\Controllers\AddressController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BrandController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProductImageController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\Api\PayWayController;
use App\Http\Controllers\Auth\PasswordResetController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/

// ================================================================
// PUBLIC ROUTES
// ================================================================

// Authentication
Route::post('/register', [AuthController::class, 'register']);

Route::post('/login', [AuthController::class, 'login'])
    ->middleware('throttle:5,1');

// Password reset
Route::post(
    '/forgot-password',
    [PasswordResetController::class, 'sendResetLink']
)->middleware('throttle:3,1');

Route::post(
    '/reset-password',
    [PasswordResetController::class, 'reset']
);

// Categories
Route::get('/categories', [CategoryController::class, 'index']);
Route::get('/categories/{category}', [CategoryController::class, 'show']);

// Brands
Route::get('/brands', [BrandController::class, 'index']);
Route::get('/brands/{brand}', [BrandController::class, 'show']);

// Products
Route::get('/products', [ProductController::class, 'index']);
Route::get('/products/{product}', [ProductController::class, 'show']);

// Reviews
Route::get(
    '/products/{product}/reviews',
    [ReviewController::class, 'index']
);


// ================================================================
// ABA PAYWAY CALLBACK
// IMPORTANT: PUBLIC - ABA cannot send your Sanctum token
// ================================================================

Route::post(
    '/payments/aba/callback',
    [PayWayController::class, 'callback']
)->name('payway.callback');


// ================================================================
// PROTECTED ROUTES
// ================================================================

Route::middleware('auth:sanctum')->group(function () {

    // ------------------------------------------------------------
    // Authentication
    // ------------------------------------------------------------

    Route::post('/logout', [AuthController::class, 'logout']);

    Route::get('/me', [AuthController::class, 'me']);

    Route::post(
        '/profile/image',
        [ProfileController::class, 'uploadProfileImage']
    );


    // ------------------------------------------------------------
    // Addresses
    // ------------------------------------------------------------

    Route::apiResource(
        'addresses',
        AddressController::class
    );


    // ------------------------------------------------------------
    // Cart
    // ------------------------------------------------------------

    Route::get('/cart', [CartController::class, 'index']);

    Route::post(
        '/cart/items',
        [CartController::class, 'store']
    );

    Route::put(
        '/cart/items/{itemId}',
        [CartController::class, 'update']
    );

    Route::delete(
        '/cart/items/{itemId}',
        [CartController::class, 'destroy']
    );

    Route::delete(
        '/cart',
        [CartController::class, 'clear']
    );


    // ------------------------------------------------------------
    // Orders
    // ------------------------------------------------------------

    Route::get('/orders', [OrderController::class, 'index']);

    Route::get(
        '/orders/{order}',
        [OrderController::class, 'show']
    );

    Route::post(
        '/orders',
        [OrderController::class, 'store']
    );


    // ------------------------------------------------------------
    // ABA PAYWAY
    // ------------------------------------------------------------

    // Create ABA QR payment
    Route::post(
        '/payments/aba/create',
        [PayWayController::class, 'createPayment']
    );

    // React checks this every 5 seconds
    Route::post(
        '/payments/aba/check',
        [PayWayController::class, 'checkPayment']
    );


    // ------------------------------------------------------------
    // Reviews
    // ------------------------------------------------------------

    Route::get(
        '/reviewable-items',
        [ReviewController::class, 'reviewable']
    );

    Route::post(
        '/reviews',
        [ReviewController::class, 'store']
    );

    Route::put(
        '/reviews/{review}',
        [ReviewController::class, 'update']
    );

    Route::delete(
        '/reviews/{review}',
        [ReviewController::class, 'destroy']
    );


    // ------------------------------------------------------------
    // OLD / OTHER PAYMENT SYSTEM
    // ------------------------------------------------------------
    // Keep these only if you are still using PaymentController
    // for another payment method.

    Route::post(
        '/orders/{order}/payment',
        [PaymentController::class, 'generate']
    );

    Route::get(
        '/payments/{payment}/status',
        [PaymentController::class, 'checkStatus']
    );
});


// ================================================================
// ADMIN ROUTES
// ================================================================

Route::middleware([
    'auth:sanctum',
    'admin'
])->group(function () {

    // ------------------------------------------------------------
    // Categories
    // ------------------------------------------------------------

    Route::post(
        '/categories',
        [CategoryController::class, 'store']
    );

    Route::put(
        '/categories/{category}',
        [CategoryController::class, 'update']
    );

    Route::delete(
        '/categories/{category}',
        [CategoryController::class, 'destroy']
    );


    // ------------------------------------------------------------
    // Brands
    // ------------------------------------------------------------

    Route::post(
        '/brands',
        [BrandController::class, 'store']
    );

    Route::put(
        '/brands/{brand}',
        [BrandController::class, 'update']
    );

    Route::delete(
        '/brands/{brand}',
        [BrandController::class, 'destroy']
    );

    Route::post(
        '/brands/{brand}/logo',
        [BrandController::class, 'uploadLogo']
    );


    // ------------------------------------------------------------
    // Products
    // ------------------------------------------------------------

    Route::post(
        '/products',
        [ProductController::class, 'store']
    );

    Route::put(
        '/products/{product}',
        [ProductController::class, 'update']
    );

    Route::delete(
        '/products/{product}',
        [ProductController::class, 'destroy']
    );

    Route::post(
        '/products/{product}/images',
        [ProductImageController::class, 'store']
    );

    Route::delete(
        '/products/{product}/images',
        [ProductImageController::class, 'destroy']
    );

    Route::patch(
        '/products/{product}/images/primary',
        [ProductImageController::class, 'setPrimary']
    );


    // ------------------------------------------------------------
    // Dashboard
    // ------------------------------------------------------------

    Route::get(
        '/admin/dashboard/summary',
        [DashboardController::class, 'summary']
    );

    Route::get(
        '/admin/dashboard/sales-trend',
        [DashboardController::class, 'salesTrend']
    );


    // ------------------------------------------------------------
    // Admin Orders
    // ------------------------------------------------------------

    Route::get(
        '/admin/orders',
        [OrderController::class, 'adminIndex']
    );

    Route::patch(
        '/admin/orders/{order}/status',
        [OrderController::class, 'updateStatus']
    );


    // ------------------------------------------------------------
    // Admin Reviews
    // ------------------------------------------------------------

    Route::get(
        '/admin/reviews',
        [ReviewController::class, 'adminIndex']
    );
});

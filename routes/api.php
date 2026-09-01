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
use App\Http\Controllers\SkinTypeController;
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

// ------------------------------------------------------------
// Authentication
// ------------------------------------------------------------

Route::post('/register', [AuthController::class, 'register']);

Route::post('/login', [AuthController::class, 'login'])
    ->middleware('throttle:5,1');


// ------------------------------------------------------------
// Password Reset
// ------------------------------------------------------------

Route::post(
    '/forgot-password',
    [PasswordResetController::class, 'sendResetLink']
)->middleware('throttle:3,1');

Route::post(
    '/reset-password',
    [PasswordResetController::class, 'reset']
);


// ------------------------------------------------------------
// Categories
// ------------------------------------------------------------

Route::get(
    '/categories',
    [CategoryController::class, 'index']
);

Route::get(
    '/categories/{category}',
    [CategoryController::class, 'show']
);


// ------------------------------------------------------------
// Brands
// ------------------------------------------------------------

Route::get(
    '/brands',
    [BrandController::class, 'index']
);

Route::get(
    '/brands/{brand}',
    [BrandController::class, 'show']
);


// ------------------------------------------------------------
// Skin Types
// ------------------------------------------------------------

Route::get(
    '/skin-types',
    [SkinTypeController::class, 'index']
);

Route::get(
    '/skin-types/{skinType}',
    [SkinTypeController::class, 'show']
);


// ------------------------------------------------------------
// Products
// ------------------------------------------------------------

Route::get(
    '/products',
    [ProductController::class, 'index']
);

Route::get(
    '/products/{product}',
    [ProductController::class, 'show']
);


// ------------------------------------------------------------
// Product Reviews
// ------------------------------------------------------------

Route::get(
    '/products/{product}/reviews',
    [ReviewController::class, 'index']
);


// ================================================================
// PROTECTED ROUTES
// ================================================================

Route::middleware('auth:sanctum')->group(function () {

    // ------------------------------------------------------------
    // Authentication
    // ------------------------------------------------------------

    Route::post(
        '/logout',
        [AuthController::class, 'logout']
    );

    Route::get(
        '/me',
        [AuthController::class, 'me']
    );


    // ------------------------------------------------------------
    // Profile
    // ------------------------------------------------------------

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

    Route::get(
        '/cart',
        [CartController::class, 'index']
    );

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

    Route::get(
        '/orders',
        [OrderController::class, 'index']
    );

    Route::get(
        '/orders/{order}',
        [OrderController::class, 'show']
    );

    Route::post(
        '/orders',
        [OrderController::class, 'store']
    );


    // ------------------------------------------------------------
    // Bakong KHQR Payment
    // ------------------------------------------------------------

    Route::post(
        '/orders/{order}/payment',
        [PaymentController::class, 'generate']
    );

    Route::get(
        '/payments/{payment}/status',
        [PaymentController::class, 'checkStatus']
    );

    Route::post(
        '/payments/{payment}/cancel',
        [PaymentController::class, 'cancel']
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
});


// ================================================================
// ADMIN ROUTES
// ================================================================

Route::middleware([
    'auth:sanctum',
    'admin',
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
    // Skin Types
    // ------------------------------------------------------------

    Route::post(
        '/skin-types',
        [SkinTypeController::class, 'store']
    );

    Route::put(
        '/skin-types/{skinType}',
        [SkinTypeController::class, 'update']
    );

    Route::delete(
        '/skin-types/{skinType}',
        [SkinTypeController::class, 'destroy']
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


    // ------------------------------------------------------------
    // Product Images
    // ------------------------------------------------------------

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

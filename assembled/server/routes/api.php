<?php

use App\\Helpers\\Common;
use App\\Http\\Controllers\\Api\\I18nController;
use App\\Http\\Controllers\\Api\\LanguageController;
use App\\Http\\Controllers\\Api\\V1\\AuthController;
use App\\Http\\Controllers\\Api\\V1\\CommunityController;
use App\\Http\\Controllers\\Api\\V1\\HomeController;
use App\\Http\\Controllers\\Api\\V1\\UploadLinkController;
use App\\Http\\Controllers\\Api\\V1\\UserController;
use App\\Http\\Controllers\\VersionController;
use App\\Models\\User;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\Route;


// HAProxy health check endpoint. Reports only the active platform-admin sign-in identity.
Route::get('/health', function () {
    try {
        $admin = \\Illuminate\\Support\\Facades\\DB::table('admin_users')
            ->where('type', 'employee')
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->first(['email']);
    } catch (\\Throwable $e) {
        $admin = null;
    }

    return response()->json([
        'status' => 'ok',
        'admin_exists' => $admin !== null,
        'admin_email' => $admin?->email,
    ], 200);
})->withoutMiddleware(['throttle:api', 'throttle']);
Route::prefix(config('app.api_prefix'))->group(function () {
    Route::prefix('config')->group(function () {
        Route::post('app-check', [VersionController::class, 'versionAndCache']);
        // Public, read-only bootstrap settings are needed by a fresh install before sign-in.
        Route::get('settings', [VersionController::class, 'settings']);
        // The same features app-check answers, read only (no settings row is written).
        Route::get('features', [VersionController::class, 'features']);
    });

    // The Terms of Service and the Privacy Policy, read by the sign-in screen before anyone has an account: public, read only.
    Route::get('legal/{doc}', [\\App\\Http\\Controllers\\Api\\LegalController::class, 'show'])
        ->whereIn('doc', ['privacy', 'terms'])->middleware('throttle:60,1');

    // Local (white-label) equivalent of the cloud pre-signed upload flow. The
    // app PUTs raw bytes here after asking generate-upload-link (or a feature's link route) for a
    // signed URL. Defence in depth: 'signed' (HMAC on the exact object name +
    // TTL) AND 'auth:sanctum' — the app sends its bearer on the PUT via the same
    // Dio interceptor, so an unauthenticated write is rejected even if a signed
    // URL leaked. Narrow throttle caps abuse. Named routes referenced by
    // App\\Helpers\\LocalUpload.
    Route::put('/media/local/{name}', [\\App\\Http\\Controllers\\Api\\V1\\LocalUploadController::class, 'put'])
        ->where('name', '.*')->middleware(['auth:sanctum', 'checkLatestToken', 'signed', 'throttle:120,1'])->name('media.local.upload');
    Route::delete('/media/local/{name}', [\\App\\Http\\Controllers\\Api\\V1\\LocalUploadController::class, 'delete'])
        ->where('name', '.*')->middleware(['auth:sanctum', 'checkLatestToken', 'signed', 'throttle:120,1'])->name('media.local.delete');

    // The app's theme colours: the base, not a feature (a base without them renders a white screen). colors/v2 is the
    // backward-compatible alias every shipped app build hardcodes, same action and body.
    Route::get('colors', [\\App\\Http\\Controllers\\Api\\V1\\ColorController::class, 'index']);
    Route::get('colors/v2', [\\App\\Http\\Controllers\\Api\\V1\\ColorController::class, 'index']);

    Route::get('firebase-config', [\\App\\Http\\Controllers\\Api\\V1\\ConfigController::class, 'firebaseConfig']);

    // Pusher's webhooks (channel occupied / vacated, presence, client events): no session, believed only by their HMAC signature
    Route::post('realtime/webhook', [\\App\\Http\\Controllers\\Api\\V1\\RealtimeWebhookController::class, 'handle']);

    // v2 — user/entity/charge enumeration surfaces. Previously exposed
    // unauthenticated (registered before the auth:sanctum group below); gated
    // behind sanctum so only authenticated callers can enumerate this data.
    // adminOrSanctum: the panel's select2 dropdowns call these with an 'admin'
    // session (no bearer token) — plain auth:sanctum 401'd them all and every
    // admin-form user picker rendered empty. App callers still go through the
    // identical sanctum + checkLatestToken pipeline inside the middleware.
    // The pickers of the features' screens are registered by those features, in the same group.
    Route::prefix('search')->name('search.')->middleware(['adminOrSanctum'])->group(function () {
        Route::get('users', [UserController::class, 'search'])->name('users');
        Route::get('users2', [UserController::class, 'search2'])->name('users2');
        Route::get('language', [LanguageController::class, 'searchLanguage'])->name('language');
    });

    // authorization
    Route::prefix('auth')->group(function () {
        Route::post('register', [AuthController::class, 'register'])->middleware('auth.rate.limit:5,1');
        Route::post('login', [AuthController::class, 'login'])->middleware('auth.rate.limit:5,1');
        Route::post('email/register', [\\App\\Http\\Controllers\\Api\\V1\\EmailAuthController::class, 'register'])->middleware('auth.rate.limit:5,1');
        Route::post('email/verify', [\\App\\Http\\Controllers\\Api\\V1\\EmailAuthController::class, 'verify'])->middleware('auth.rate.limit:10,1');
        Route::post('email/forgot', [\\App\\Http\\Controllers\\Api\\V1\\EmailAuthController::class, 'forgot'])->middleware('auth.rate.limit:5,1');
        Route::post('email/reset', [\\App\\Http\\Controllers\\Api\\V1\\EmailAuthController::class, 'reset'])->middleware('auth.rate.limit:10,1');
        Route::post('recall-account', [AuthController::class, 'recallAccount'])->middleware('auth.rate.limit:3,1');
        Route::post('restore-account', [AuthController::class, 'restoreAccount'])->middleware('auth.rate.limit:5,1');
    });

    Route::middleware(['throttle:realtime-auth', 'auth:sanctum', 'checkLatestToken', 'generalBan'])->withoutMiddleware('throttle:api')->group(function () {
        Route::post('/broadcasting/auth', [\\App\\Http\\Controllers\\Api\\V1\\RealtimeAuthController::class, 'channelAuth']);
        Route::post('/broadcasting/user-auth', [\\App\\Http\\Controllers\\Api\\V1\\RealtimeAuthController::class, 'userAuth']);
    });

    // all route with auth
    Route::middleware(['auth:sanctum', 'checkLatestToken', 'generalBan', 'update.last.seen'])->group(
        function () {
            Route::post('/generate-upload-link', [UploadLinkController::class, 'uploadLink']);
            Route::prefix('config')->group(function () {
                // settings is intentionally public above; only private config reads remain here.
                Route::post('keys-values', [\\App\\Http\\Controllers\\Api\\V1\\ConfigController::class, 'getConfigValues']);
            });
            Route::get('user-app-setting', [UserController::class, 'appSetting'])->middleware('http.cache');
            Route::post('auth/logout', [UserController::class, 'logout']);
            Route::post('auth/offline', [UserController::class, 'offline']);
            Route::post('auth/ping', [UserController::class, 'ping']);
            Route::prefix('users')->group(function () {
                Route::get('/{id}', [UserController::class, 'show'])->where('id', '[0-9]+');
                Route::get('/details', [UserController::class, 'showUsersDetails']);
                Route::get('v2/{id}', [UserController::class, 'vTwoshow'])->where('id', '[0-9]+');
                Route::get('/online', [UserController::class, 'online']);
            });
            Route::prefix('account')->group(function () {
                Route::post('bind', [UserController::class, 'joinAccount'])->middleware('throttle:account-bind');
                Route::get('delete-reasons', [UserController::class, 'deleteReasons']);
                Route::post('delete', [UserController::class, 'delete']);
            });
            Route::prefix('search')->group(function () {
                Route::get('/', [CommunityController::class, 'mergeSearchV2']);
            });
            Route::prefix('community')->group(function () {
                Route::get('notifications', [CommunityController::class, 'notifications']);
                Route::post('notifications/read_all', [\\App\\Http\\Controllers\\Api\\V1\\NotificationInboxController::class, 'readAll'])->middleware('throttle:60,1');
                Route::post('notifications/{id}/read', [\\App\\Http\\Controllers\\Api\\V1\\NotificationInboxController::class, 'read'])->whereNumber('id')->middleware('throttle:120,1');
                Route::post('notifications/{id}/open', [\\App\\Http\\Controllers\\Api\\V1\\NotificationInboxController::class, 'open'])->whereNumber('id')->middleware('throttle:120,1');
            });
            Route::get('notifications/settings', [\\App\\Http\\Controllers\\Api\\V1\\UserNotificationPrefsController::class, 'show'])->name('notifications.settings.show');
            Route::put('notifications/settings', [\\App\\Http\\Controllers\\Api\\V1\\UserNotificationPrefsController::class, 'update'])->middleware('throttle:30,1')->name('notifications.settings.update');
            Route::get('images', [HomeController::class, 'getImages']);
            Route::get('my-data', [UserController::class, 'my_data']);
            Route::post('profile/update', [\\App\\Http\\Controllers\\Api\\V1\\ProfileNameController::class, 'update']);
            Route::post('profile/notification-id', [\\App\\Http\\Controllers\\Api\\V1\\ProfileNameController::class, 'notificationId']);
        }
    );

    Route::prefix('i18n')->middleware('throttle:60,1')->group(function () {
        Route::get('languages', [I18nController::class, 'languages']);
        Route::get('bundle/{code}', [I18nController::class, 'bundle'])->where('code', '[A-Za-z0-9-]{2,8}');
        Route::get('delta/{code}', [I18nController::class, 'delta'])->where('code', '[A-Za-z0-9-]{2,8}');
    });
});

Route::middleware(['adminOrSanctum', 'panelAdmin', 'adminIp', 'throttle:3,1'])->post('queue/restart', function () {
    \\Log::warning('Queue restart triggered', ['ip' => request()->ip(), 'user_id' => auth()->id(), 'time' => now()]);
    \\Artisan::call('queue:restart');
    return response()->json(['success' => true, 'message' => __('Queue workers restarted successfully'), 'output' => \\Artisan::output()]);
});

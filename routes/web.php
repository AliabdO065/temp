<?php

use App\Http\Controllers\AdminController as Admin;
use App\Http\Controllers\AuthController as Auth;
use App\Http\Controllers\CheckoutController as Checkout;
use App\Http\Controllers\LearningAdminController;
use App\Http\Controllers\LearningController;
use App\Http\Controllers\PracticeController;
use App\Http\Controllers\PublicController as PublicSite;
use App\Http\Controllers\StudentController as Student;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/sitemap.xml', [PublicSite::class, 'sitemap']);
Route::get('/robots.txt', fn () => response(app()->environment('production') ? "User-agent: *\nAllow: /\nDisallow: /admin\nDisallow: /account\nDisallow: /checkout\nDisallow: /login\nDisallow: /register\nDisallow: /review/\nSitemap: ".url('/sitemap.xml') : "User-agent: *\nDisallow: /\n")->header('Content-Type', 'text/plain'));
Route::get('/review/{stage}', [PublicSite::class, 'review'])->middleware(['signed', 'throttle:academy-review'])->name('review');
Route::post('/review/close', function () {
    session()->forget('review');

    return redirect('/');
})->name('review.close');
Route::post('/paypal/webhook', [Checkout::class, 'webhook'])->middleware('throttle:academy-webhook');
Route::group([], function () {
    Route::get('/', [PublicSite::class, 'index'])->name('home');
    Route::get('/about', [PublicSite::class, 'about']);
    Route::get('/contact', [PublicSite::class, 'contact']);
    Route::post('/contact', [PublicSite::class, 'sendContact'])->middleware('throttle:academy-contact');
    Route::get('/policies/{slug}', [PublicSite::class, 'policy']);
    Route::middleware('stage:2')->group(function () {
        Route::get('/courses', [PublicSite::class, 'catalog']);
        Route::get('/courses/{slug}', [PublicSite::class, 'course']);
        Route::get('/tcf-preparation', [PublicSite::class, 'preparation']);
        Route::get('/pricing', [PublicSite::class, 'pricing']);
        Route::get('/resources', [PublicSite::class, 'resources']);
        Route::get('/resources/{slug}', [PublicSite::class, 'article']);
    });
    Route::get('/login', [Auth::class, 'form'])->name('login');
    Route::post('/login', [Auth::class, 'login'])->middleware('throttle:academy-login');
    Route::middleware('stage:3')->group(function () {
        Route::get('/topics/{skill?}', [PracticeController::class, 'topics'])->whereIn('skill', ['writing', 'speaking']);
        Route::get('/register', [Auth::class, 'form'])->defaults('mode', 'register');
        Route::post('/register', [Auth::class, 'register'])->middleware('throttle:academy-register');
        Route::get('/forgot-password', [Auth::class, 'form'])->defaults('mode', 'forgot');
        Route::post('/forgot-password', [Auth::class, 'forgot'])->middleware('throttle:academy-forgot');
        Route::get('/reset-password/{token}', [Auth::class, 'resetForm']);
        Route::post('/reset-password', [Auth::class, 'reset'])->middleware('throttle:academy-reset');
    });
    Route::post('/logout', [Auth::class, 'logout'])->middleware('auth');
    Route::middleware(['auth', 'stage:3'])->prefix('account')->group(function () {
        Route::get('/', [Student::class, 'index']);
        Route::get('/verify', fn () => view('auth.verify'))->name('verification.notice');
        Route::get('/verify/{id}/{hash}', [Auth::class, 'verify'])->middleware('signed')->name('account.verify');
        Route::post('/verify', [Auth::class, 'resend'])->middleware('throttle:academy-verify');
        Route::get('/courses', [Student::class, 'courses']);
        Route::get('/bookings', [Student::class, 'lessons']);
        Route::get('/payments', [Student::class, 'payments']);
        Route::get('/profile', [Student::class, 'profile']);
        Route::put('/profile', [Student::class, 'saveProfile']);
        Route::delete('/profile', [Student::class, 'deleteProfile']);
        Route::get('/materials/{id}', [Student::class, 'material'])->whereNumber('id');
        Route::get('/receipts/{id}', [Student::class, 'receipt'])->whereNumber('id');
        Route::middleware('verified')->group(function () {
            Route::get('/book', [Student::class, 'booking']);
            Route::post('/book', [Student::class, 'reserve'])->middleware('throttle:academy-booking');
            Route::patch('/bookings/{id}/cancel', [Student::class, 'cancel'])->whereNumber('id');
        });
    });
    Route::middleware(['auth', 'verified', 'stage:4'])->group(function () {
        Route::get('/checkout/{id}', [Checkout::class, 'show'])->whereNumber('id');
        Route::post('/checkout/{id}', [Checkout::class, 'create'])->whereNumber('id')->middleware('throttle:academy-checkout');
        Route::get('/checkout/return', [Checkout::class, 'complete'])->name('checkout.return');
        Route::get('/checkout/cancel', [Checkout::class, 'cancel'])->name('checkout.cancel');
    });
    Route::middleware(['auth', 'administrator'])->prefix('admin')->group(function () {
        Route::get('/', [Admin::class, 'index']);
        Route::get('/content/{kind}', [Admin::class, 'contents']);
        Route::get('/content/{kind}/create', [Admin::class, 'contentForm']);
        Route::get('/content/{kind}/{id}/edit', [Admin::class, 'contentForm'])->whereNumber('id');
        Route::post('/content/{kind}', [Admin::class, 'saveContent']);
        Route::put('/content/{kind}/{id}', [Admin::class, 'saveContent'])->whereNumber('id');
        Route::delete('/content/{kind}/{id}', [Admin::class, 'deleteContent'])->whereNumber('id');
        Route::post('/materials/{id}', [Admin::class, 'uploadMaterial'])->whereNumber('id');
        Route::delete('/materials/{id}', [Admin::class, 'deleteMaterial'])->whereNumber('id');
        Route::get('/students', [Admin::class, 'students']);
        Route::get('/students/{id}', [Admin::class, 'student'])->whereNumber('id');
        Route::patch('/students/{id}', [Admin::class, 'studentStatus'])->whereNumber('id');
        Route::get('/bookings', [Admin::class, 'bookings']);
        Route::patch('/bookings/{id}', [Admin::class, 'bookingStatus'])->whereNumber('id');
        Route::get('/availability', [Admin::class, 'availability']);
        Route::post('/availability', [Admin::class, 'saveAvailability']);
        Route::delete('/availability/{id}', [Admin::class, 'deleteRule'])->whereNumber('id');
        Route::post('/availability/generate', [Admin::class, 'generate']);
        Route::post('/blocked', [Admin::class, 'block']);
        Route::delete('/blocked/{id}', [Admin::class, 'unblock'])->whereNumber('id');
        Route::get('/payments', [Admin::class, 'payments']);
        Route::get('/payments/export', [Admin::class, 'csv']);
        Route::get('/payments/{id}', [Admin::class, 'payment'])->whereNumber('id');
        Route::post('/payments/{id}/refund', [Admin::class, 'refund'])->whereNumber('id');
        Route::get('/messages', [Admin::class, 'messages']);
        Route::delete('/messages/{id}', [Admin::class, 'deleteMessage'])->whereNumber('id');
        Route::get('/mail', [Admin::class, 'mail']);
        Route::post('/mail/{id}/retry', [Admin::class, 'retryMail'])->whereNumber('id');
        Route::get('/settings', [Admin::class, 'settings']);
        Route::put('/settings', [Admin::class, 'saveSettings']);
        Route::get('/stages', [Admin::class, 'stages']);
        Route::put('/stages', [Admin::class, 'saveStage']);
        Route::post('/stages/revoke', [Admin::class, 'revoke']);
    });
});

Route::middleware('stage:2')->get('/subscriptions', [LearningController::class, 'plans']);
Route::middleware(['auth', 'stage:3'])->prefix('account')->group(function () {
    Route::get('/learning', [LearningController::class, 'path']);
    Route::get('/results/{id}', [LearningController::class, 'result'])->whereNumber('id');
    Route::get('/placement', [LearningController::class, 'placement']);
    Route::post('/placement', [LearningController::class, 'grade'])->middleware('throttle:academy-placement');
    Route::get('/practice', [PracticeController::class, 'index']);
    Route::post('/practice/{id}', [PracticeController::class, 'start'])->whereNumber('id')->middleware('throttle:academy-practice');
    Route::get('/practice/{id}/audio', [PracticeController::class, 'audio'])->whereNumber('id');
    Route::get('/practice/questions/{id}/{type}', [PracticeController::class, 'questionMedia'])->whereNumber('id')->whereIn('type', ['image', 'audio']);
    Route::get('/practice/attempts/{id}', [PracticeController::class, 'show'])->whereNumber('id');
    Route::post('/practice/attempts/{id}', [PracticeController::class, 'submit'])->whereNumber('id')->middleware('throttle:academy-practice');
    Route::get('/practice/attempts/{id}/recording', [PracticeController::class, 'recording'])->whereNumber('id');
    Route::get('/levels/{id}', [LearningController::class, 'level'])->whereNumber('id');
    Route::get('/lessons/{id}', [LearningController::class, 'lesson'])->whereNumber('id');
    Route::get('/lessons/{id}/file', [LearningController::class, 'file'])->whereNumber('id');
    Route::get('/subscriptions', [LearningController::class, 'subscriptions']);
    Route::get('/transfer-proofs/{id}', [LearningController::class, 'proof'])->whereNumber('id');
    Route::middleware('stage:4')->group(function () {
        Route::get('/subscribe/{id}', [LearningController::class, 'subscribe'])->whereNumber('id');
        Route::post('/subscribe/{id}', [LearningController::class, 'transfer'])->whereNumber('id')->middleware('throttle:academy-transfer');
    });
});
Route::middleware(['auth', 'administrator'])->prefix('admin')->group(function () {
    Route::get('/features', fn () => view('admin.features'));
    Route::post('/language/{locale}', function (string $locale) {
        abort_unless(in_array($locale, ['ar', 'en']), 404);
        session(['admin_locale' => $locale]);

        return back();
    });
    Route::get('/transfers', [LearningAdminController::class, 'requests']);
    Route::get('/transfers/{id}', [LearningAdminController::class, 'inspect'])->whereNumber('id');
    Route::post('/transfers/{id}', [LearningAdminController::class, 'review'])->whereNumber('id');
    Route::get('/transfer-proofs/{id}', [LearningController::class, 'proof'])->whereNumber('id');
    Route::patch('/subscriptions/{id}', [LearningAdminController::class, 'subscription'])->whereNumber('id');
    Route::get('/learning/{kind}', [LearningAdminController::class, 'index']);
    Route::get('/learning/{kind}/create', [LearningAdminController::class, 'form']);
    Route::get('/learning/{kind}/{id}/edit', [LearningAdminController::class, 'form'])->whereNumber('id');
    Route::post('/learning/{kind}', [LearningAdminController::class, 'save']);
    Route::put('/learning/{kind}/{id}', [LearningAdminController::class, 'save'])->whereNumber('id');
    Route::delete('/learning/{kind}/{id}', [LearningAdminController::class, 'delete'])->whereNumber('id');
});

Route::post('/language/{locale}', function (Request $request, string $locale) {
    abort_unless(in_array($locale, ['fr', 'ar', 'en', 'es']), 404);
    $request->session()->put('locale', $locale);
    if ($request->user()) {
        $request->user()->forceFill(['locale' => $locale])->save();
    }
    $return = $request->input('return', '/');
    if (! is_string($return) || ! str_starts_with($return, '/') || str_starts_with($return, '//') || str_contains($return, '\\') || preg_match('/[\x00-\x1f\x7f]/', $return)) {
        $return = '/';
    }

    return redirect($return)->withCookie(cookie()->forever('academy_language', $locale, '/', null, request()->isSecure(), true, false, 'lax'));
})->whereIn('locale', ['fr', 'ar', 'en', 'es'])->middleware('throttle:academy-language')->name('language');
// Compatibility for old bookmarks. Never redirect state-changing requests.
Route::get('/{legacyLocale}/{path?}', function (Request $request, string $legacyLocale, ?string $path = null) {
    session(['locale' => $legacyLocale]);

    return redirect('/'.ltrim($path ?? '', '/').($request->getQueryString() ? '?'.$request->getQueryString() : ''));
})->whereIn('legacyLocale', ['fr', 'ar', 'en', 'es'])->where('path', '.*');

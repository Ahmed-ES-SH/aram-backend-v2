<?php

use App\Http\Controllers\Content\AboutController;
use App\Http\Controllers\Content\CategoryController;
use App\Http\Controllers\Content\FooterLinkController;
use App\Http\Controllers\Content\HomePageController;
use App\Http\Controllers\Content\KeywordController;
use App\Http\Controllers\Content\MemberController;
use App\Http\Controllers\Content\PrivacyPolicyController;
use App\Http\Controllers\Content\QuestionAnswerController;
use App\Http\Controllers\Content\SlideController;
use App\Http\Controllers\Content\SocialAccountController;
use App\Http\Controllers\Content\SubCategoryController;
use App\Http\Controllers\Content\TermsConditionController;
use App\Http\Controllers\Content\VariableDataController;
use App\Http\Controllers\Content\WebsiteVideoController;
use App\Http\Middleware\CachePublicResponse;
use App\Http\Middleware\DeprecatedRoute;
use App\Models\Category;
use Illuminate\Support\Facades\Route;

// Content domain: the website's editable texts, images and videos, slides, categories and
// sub-categories, FAQs, footer links, the user privacy and terms points, social accounts,
// keywords and newsletter members.

$deprecated = fn (string $successor): string => DeprecatedRoute::ALIAS.':/api/'.$successor;

// Guests get these from a cache that every write to the content they show drops.
Route::middleware(CachePublicResponse::ALIAS.':'.Category::CONTENT_CACHE)->group(function () {
    Route::get('/footer-lists', [FooterLinkController::class, 'getLinksByList'])->name('footer-lists.index');
    Route::get('/variable-data', [VariableDataController::class, 'getVariablesData'])->name('variable-data.show');
    Route::get('/main-sections', [VariableDataController::class, 'getMainSections'])->name('main-sections.index');
    Route::get('/social-accounts', [SocialAccountController::class, 'getAccounts'])->name('social-accounts.show');
    Route::get('/social-accounts/whatsapp', [SocialAccountController::class, 'getWhatsappNumber'])->name('social-accounts.whatsapp');
    Route::get('/website-videos', [WebsiteVideoController::class, 'getVideo'])->name('website-videos.show');
    Route::get('/website-videos/main-page', [WebsiteVideoController::class, 'getMainPageVideos'])->name('website-videos.main-page');
    Route::get('/home-sections/hero-status', [HomePageController::class, 'activeHeroSection'])->name('home-sections.hero-status');
    Route::get('/home-sections/{id}', [HomePageController::class, 'getSection'])->whereNumber('id')->name('home-sections.show');
    Route::get('/slides/active', [SlideController::class, 'activeSlides'])->name('slides.active');
    Route::get('/keywords', [KeywordController::class, 'index'])->name('keywords.index');
    Route::get('/user-policies', [PrivacyPolicyController::class, 'index'])->name('user-policies.index');
    Route::get('/user-terms', [TermsConditionController::class, 'index'])->name('user-terms.index');
    Route::get('/faqs', [QuestionAnswerController::class, 'approvedQuestions'])->name('faqs.index');

    Route::controller(AboutController::class)->prefix('about')->name('about.')->group(function () {
        Route::get('/', 'index')->name('show');
        Route::get('/logo', 'getLogo')->name('logo');
        Route::get('/cooperation-file', 'getcooperation_pdf')->name('cooperation-file');
    });

    Route::controller(CategoryController::class)->prefix('categories')->name('categories.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/featured', 'publicCategories')->name('featured');
        Route::get('/all', 'AllPublicCategories')->name('all');
        Route::get('/by-state', 'activeCategories')->name('by-state');
        Route::get('/with-sub-categories', 'activeCategoriesWithSubCategories')->name('with-sub-categories');
    });

    Route::controller(SubCategoryController::class)->prefix('sub-categories')->name('sub-categories.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/by-parent', 'getSubCategoriesByParent')->name('by-parent');
        Route::get('/featured', 'publicSubCategories')->name('featured');
        Route::get('/all', 'AllSubCategories')->name('all');
    });
});

Route::post('/members', [MemberController::class, 'subscribe'])->middleware('throttle:newsletter')->name('members.store');
Route::get('/members/{member}/confirm', [MemberController::class, 'confirm'])->whereNumber('member')->middleware('signed:relative')->name('members.confirm');
Route::match(['get', 'post'], '/members/{member}/unsubscribe', [MemberController::class, 'unsubscribeByLink'])
    ->whereNumber('member')->middleware('signed:relative')->name('members.unsubscribe');

// Deprecated public aliases, kept while the frontend moves to the URLs above.
Route::get('/all-lists', [FooterLinkController::class, 'getLinksByList'])->middleware($deprecated('footer-lists'));
Route::get('/get-variable-data', [VariableDataController::class, 'getVariablesData'])->middleware($deprecated('variable-data'));
Route::get('/get-main-sections', [VariableDataController::class, 'getMainSections'])->middleware($deprecated('main-sections'));
Route::get('/social-contact-info', [SocialAccountController::class, 'getAccounts'])->middleware($deprecated('social-accounts'));
Route::get('/get-whatsapp-number', [SocialAccountController::class, 'getWhatsappNumber'])->middleware($deprecated('social-accounts/whatsapp'));
Route::get('/get-video', [WebsiteVideoController::class, 'getVideo'])->middleware($deprecated('website-videos'));
Route::get('/get-main-page-videos', [WebsiteVideoController::class, 'getMainPageVideos'])->middleware($deprecated('website-videos/main-page'));
Route::get('/get-section/{id}', [HomePageController::class, 'getSection'])->middleware($deprecated('home-sections/{id}'));
Route::get('/active-hero-section', [HomePageController::class, 'activeHeroSection'])->middleware($deprecated('home-sections/hero-status'));
Route::get('/active-slides', [SlideController::class, 'activeSlides'])->middleware($deprecated('slides/active'));
Route::get('/public-categories', [CategoryController::class, 'publicCategories'])->middleware($deprecated('categories/featured'));
Route::get('/all-public-categories', [CategoryController::class, 'AllPublicCategories'])->middleware($deprecated('categories/all'));
Route::get('/categories-by-state', [CategoryController::class, 'activeCategories'])->middleware($deprecated('categories/by-state'));
Route::get('/categories-with-subcategories', [CategoryController::class, 'activeCategoriesWithSubCategories'])->middleware($deprecated('categories/with-sub-categories'));
Route::get('/sub-categories-by-parent', [SubCategoryController::class, 'getSubCategoriesByParent'])->middleware($deprecated('sub-categories/by-parent'));
Route::get('/public-sub-categories', [SubCategoryController::class, 'publicSubCategories'])->middleware($deprecated('sub-categories/featured'));
Route::get('/all-public-sub-categories', [SubCategoryController::class, 'AllSubCategories'])->middleware($deprecated('sub-categories/all'));
Route::get('/users-points', [PrivacyPolicyController::class, 'index'])->middleware($deprecated('user-policies'));
Route::get('/users-terms', [TermsConditionController::class, 'index'])->middleware($deprecated('user-terms'));
Route::get('/details', [AboutController::class, 'index'])->middleware($deprecated('about'));
Route::get('/get-logo', [AboutController::class, 'getLogo'])->middleware($deprecated('about/logo'));
Route::get('/get-cooperation-file', [AboutController::class, 'getcooperation_pdf'])->middleware($deprecated('about/cooperation-file'));
Route::get('/approvedQuestions', [QuestionAnswerController::class, 'approvedQuestions'])->middleware($deprecated('faqs'));
Route::post('/subscribe', [MemberController::class, 'subscribe'])->middleware(['throttle:newsletter', $deprecated('members')]);

Route::middleware(['auth:sanctum', 'checkAdmin', 'throttle:admin'])->prefix('dashboard')->name('dashboard.')->group(function () {
    Route::put('/variable-data', [VariableDataController::class, 'updateVariablesData'])->name('variable-data.update');
    Route::put('/website-videos', [WebsiteVideoController::class, 'updateVideo'])->name('website-videos.update');
    Route::put('/home-sections/{id}', [HomePageController::class, 'updateSection'])->whereNumber('id')->name('home-sections.update');
    Route::put('/social-accounts', [SocialAccountController::class, 'update'])->name('social-accounts.update');
    Route::put('/about', [AboutController::class, 'update'])->name('about.update');
    Route::put('/about/cooperation-file', [AboutController::class, 'uploadcooperation_pdf'])->name('about.cooperation-file');
    Route::post('/keywords', [KeywordController::class, 'store'])->name('keywords.store');
    Route::delete('/keywords/{keyword}', [KeywordController::class, 'destroy'])->whereNumber('keyword')->name('keywords.destroy');

    Route::controller(SlideController::class)->prefix('slides')->name('slides.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
        Route::put('/{id}', 'update')->whereNumber('id')->name('update');
        Route::delete('/{id}', 'destroy')->whereNumber('id')->name('destroy');
    });

    Route::controller(CategoryController::class)->prefix('categories')->name('categories.')->group(function () {
        Route::post('/', 'store')->name('store');
        Route::get('/search', 'search')->name('search');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
        Route::put('/{id}', 'update')->whereNumber('id')->name('update');
        Route::put('/{id}/state', 'updateState')->whereNumber('id')->name('state');
        Route::delete('/{id}', 'destroy')->whereNumber('id')->name('destroy');
    });

    Route::controller(SubCategoryController::class)->prefix('sub-categories')->name('sub-categories.')->group(function () {
        Route::post('/', 'store')->name('store');
        Route::get('/search', 'search')->name('search');
        Route::get('/by-state', 'activeSubCategories')->name('by-state');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
        Route::put('/{id}', 'update')->whereNumber('id')->name('update');
        Route::put('/{id}/state', 'updateState')->whereNumber('id')->name('state');
        Route::delete('/{id}', 'destroy')->whereNumber('id')->name('destroy');
    });

    Route::controller(QuestionAnswerController::class)->prefix('faqs')->name('faqs.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
        Route::put('/{id}', 'update')->whereNumber('id')->name('update');
        Route::delete('/{id}', 'destroy')->whereNumber('id')->name('destroy');
    });

    Route::controller(FooterLinkController::class)->prefix('footer-links')->name('footer-links.')->group(function () {
        Route::post('/', 'store')->name('store');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
        Route::put('/{id}', 'update')->whereNumber('id')->name('update');
        Route::delete('/{id}', 'destroy')->whereNumber('id')->name('destroy');
    });

    Route::controller(PrivacyPolicyController::class)->prefix('user-policies')->name('user-policies.')->group(function () {
        Route::post('/', 'store')->name('store');
        Route::put('/{id}', 'update')->whereNumber('id')->name('update');
        Route::delete('/{id}', 'destroy')->whereNumber('id')->name('destroy');
    });

    Route::controller(TermsConditionController::class)->prefix('user-terms')->name('user-terms.')->group(function () {
        Route::post('/', 'store')->name('store');
        Route::put('/{id}', 'update')->whereNumber('id')->name('update');
        Route::delete('/{id}', 'destroy')->whereNumber('id')->name('destroy');
    });

    Route::controller(MemberController::class)->prefix('members')->name('members.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/emails', 'getMembersEmails')->name('emails');
        Route::delete('/{id}', 'unsubscribe')->whereNumber('id')->name('destroy');
    });
});

// Deprecated admin aliases, kept while the frontend moves to the /dashboard URLs above.
Route::middleware(['auth:sanctum', 'checkAdmin', 'throttle:admin'])->group(function () use ($deprecated) {
    Route::post('/update-variable-data', [VariableDataController::class, 'updateVariablesData'])->middleware($deprecated('dashboard/variable-data'));
    Route::post('/update-video', [WebsiteVideoController::class, 'updateVideo'])->middleware($deprecated('dashboard/website-videos'));
    Route::post('/update-section/{id}', [HomePageController::class, 'updateSection'])->middleware($deprecated('dashboard/home-sections/{id}'));
    Route::post('/update-social-contact-info', [SocialAccountController::class, 'update'])->middleware($deprecated('dashboard/social-accounts'));
    Route::post('/update-details', [AboutController::class, 'update'])->middleware($deprecated('dashboard/about'));
    Route::post('/update-uploadcooperation-file', [AboutController::class, 'uploadcooperation_pdf'])->middleware($deprecated('dashboard/about/cooperation-file'));
    Route::post('/add-keyword', [KeywordController::class, 'store'])->middleware($deprecated('dashboard/keywords'));
    Route::post('/delete-keyword', [KeywordController::class, 'destroyLegacy'])->middleware($deprecated('dashboard/keywords/{keyword}'));

    Route::controller(SlideController::class)->group(function () use ($deprecated) {
        Route::get('/slides', 'index')->middleware($deprecated('dashboard/slides'));
        Route::post('/add-slide', 'store')->middleware($deprecated('dashboard/slides'));
        Route::get('/get-slide/{id}', 'show')->middleware($deprecated('dashboard/slides/{id}'));
        Route::post('/update-slide/{id}', 'update')->middleware($deprecated('dashboard/slides/{id}'));
        Route::delete('/delete-slide/{id}', 'destroy')->middleware($deprecated('dashboard/slides/{id}'));
    });

    Route::controller(CategoryController::class)->group(function () use ($deprecated) {
        Route::post('/add-category', 'store')->middleware($deprecated('dashboard/categories'));
        Route::post('/categories/search', 'search')->middleware($deprecated('dashboard/categories/search'));
        Route::get('/category/{id}', 'show')->middleware($deprecated('dashboard/categories/{id}'));
        Route::post('/update-category/{id}', 'update')->middleware($deprecated('dashboard/categories/{id}'));
        Route::post('/update-category-state/{id}', 'updateState')->middleware($deprecated('dashboard/categories/{id}/state'));
        Route::delete('/delete-category/{id}', 'destroy')->middleware($deprecated('dashboard/categories/{id}'));
    });

    Route::controller(SubCategoryController::class)->group(function () use ($deprecated) {
        Route::post('/add-sub-category', 'store')->middleware($deprecated('dashboard/sub-categories'));
        Route::post('/sub-categories/search', 'search')->middleware($deprecated('dashboard/sub-categories/search'));
        Route::get('/sub-categories-by-state', 'activeSubCategories')->middleware($deprecated('dashboard/sub-categories/by-state'));
        Route::get('/sub-category/{id}', 'show')->middleware($deprecated('dashboard/sub-categories/{id}'));
        Route::post('/update-sub-category/{id}', 'update')->middleware($deprecated('dashboard/sub-categories/{id}'));
        Route::post('/update-sub-category-state/{id}', 'updateState')->middleware($deprecated('dashboard/sub-categories/{id}/state'));
        Route::delete('/delete-sub-category/{id}', 'destroy')->middleware($deprecated('dashboard/sub-categories/{id}'));
    });

    Route::controller(QuestionAnswerController::class)->group(function () use ($deprecated) {
        Route::get('/all-faqs', 'index')->middleware($deprecated('dashboard/faqs'));
        Route::post('/add-faq', 'store')->middleware($deprecated('dashboard/faqs'));
        Route::get('/get-faq/{id}', 'show')->middleware($deprecated('dashboard/faqs/{id}'));
        Route::post('/update-faq/{id}', 'update')->middleware($deprecated('dashboard/faqs/{id}'));
        Route::delete('/delete-faq/{id}', 'destroy')->middleware($deprecated('dashboard/faqs/{id}'));
    });

    Route::controller(FooterLinkController::class)->group(function () use ($deprecated) {
        Route::post('/add-link', 'store')->middleware($deprecated('dashboard/footer-links'));
        Route::get('/get-link/{id}', 'show')->middleware($deprecated('dashboard/footer-links/{id}'));
        Route::post('/update-link/{id}', 'update')->middleware($deprecated('dashboard/footer-links/{id}'));
        Route::delete('/delete-link/{id}', 'destroy')->middleware($deprecated('dashboard/footer-links/{id}'));
    });

    Route::controller(PrivacyPolicyController::class)->group(function () use ($deprecated) {
        Route::post('/add-user-point', 'store')->middleware($deprecated('dashboard/user-policies'));
        Route::post('/update-user-point/{id}', 'update')->middleware($deprecated('dashboard/user-policies/{id}'));
        Route::delete('/user-point/{id}', 'destroy')->middleware($deprecated('dashboard/user-policies/{id}'));
    });

    Route::controller(TermsConditionController::class)->group(function () use ($deprecated) {
        Route::post('/add-user-term', 'store')->middleware($deprecated('dashboard/user-terms'));
        Route::post('/update-user-term/{id}', 'update')->middleware($deprecated('dashboard/user-terms/{id}'));
        Route::delete('/user-term/{id}', 'destroy')->middleware($deprecated('dashboard/user-terms/{id}'));
    });

    Route::controller(MemberController::class)->group(function () use ($deprecated) {
        Route::get('/members', 'index')->middleware($deprecated('dashboard/members'));
        Route::get('/get-members-emails', 'getMembersEmails')->middleware($deprecated('dashboard/members/emails'));
        Route::delete('/unsubscribe/{id}', 'unsubscribe')->middleware($deprecated('dashboard/members/{id}'));
    });
});

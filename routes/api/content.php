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
use Illuminate\Support\Facades\Route;

// start public Routes ----------

//  Footer Link Routes ----------------

Route::controller(FooterLinkController::class)->group(function () {
    Route::get('/all-lists', 'getLinksByList');
});

//  Variable Data Routes ----------------

Route::get('/get-variable-data', [VariableDataController::class, 'getVariablesData']);
Route::get('/get-main-sections', [VariableDataController::class, 'getMainSections']);

//  Social Contact Info Routes ----

Route::controller(SocialAccountController::class)->group(function () {
    Route::get('/social-contact-info', 'getAccounts');
    Route::get('/get-whatsapp-number', 'getWhatsappNumber');
});

//  Website Video Routes ----

Route::get('/get-video', [WebsiteVideoController::class, 'getVideo']);
Route::get('/get-main-page-videos', [WebsiteVideoController::class, 'getMainPageVideos']);

//  home page Routes ----------------
Route::get('/get-section/{id}', [HomePageController::class, 'getSection']);
Route::get('/active-hero-section', [HomePageController::class, 'activeHeroSection']);

//  Slides Routes ----------------

Route::get('/active-slides', [SlideController::class, 'activeSlides']);

//  main Categories Routes ----------------

Route::get('/public-categories', [CategoryController::class, 'publicCategories']);
Route::get('/all-public-categories', [CategoryController::class, 'AllPublicCategories']);
Route::get('/categories', [CategoryController::class, 'index']);

//  main Sub Categories Routes ------------

Route::get('/sub-categories-by-parent', [SubCategoryController::class, 'getSubCategoriesByParent']);
Route::get('/public-sub-categories', [SubCategoryController::class, 'publicSubCategories']);
Route::get('/all-public-sub-categories', [SubCategoryController::class, 'AllSubCategories']);
Route::get('/sub-categories', [SubCategoryController::class, 'index']);

//  keywords Routes ------------

Route::get('/keywords', [KeywordController::class, 'index']);

Route::controller(CategoryController::class)->group(function () {
    Route::get('/categories-by-state', 'activeCategories');
    // Route::delete('/multi-cats-delete', 'multiDestroy');
    Route::get('/categories-with-subcategories', 'activeCategoriesWithSubCategories');
});

//  Privacy Policy  Routes ------------

Route::get('/users-points', [PrivacyPolicyController::class, 'index']);

//  TermsCondition Routes ------

Route::get('/users-terms', [TermsConditionController::class, 'index']);

//  About Details Routes ---

Route::get('/details', [AboutController::class, 'index']);
Route::get('/get-logo', [AboutController::class, 'getLogo']);
Route::get('/get-cooperation-file', [AboutController::class, 'getcooperation_pdf']);

//  Questions Answers Routes --------------

Route::get('/approvedQuestions', [QuestionAnswerController::class, 'approvedQuestions']);

// Subscribe to the newsletter ------------

Route::post('/subscribe', [MemberController::class, 'subscribe']);

Route::middleware(['auth:sanctum', 'checkAdmin'])->group(function () {
    //  Variable Data Routes ----------------

    Route::post('/update-variable-data', [VariableDataController::class, 'updateVariablesData']);

    //  Website Video Routes ----

    Route::controller(WebsiteVideoController::class)->group(function () {
        Route::post('/update-video', 'updateVideo');
    });

    //  home page Routes ----------------

    Route::post('/update-section/{id}', [HomePageController::class, 'updateSection']);

    //  Slides Routes ----------------

    Route::controller(SlideController::class)->group(function () {
        Route::get('/slides', 'index');
        Route::post('/add-slide', 'store');
        Route::get('/get-slide/{id}', 'show');
        Route::post('/update-slide/{id}', 'update');
        Route::delete('/delete-slide/{id}', 'destroy');
    });

    // main Categories Routes ------------

    Route::controller(CategoryController::class)->group(function () {
        Route::post('/add-category', 'store');
        Route::post('/categories/search', 'search');
        Route::get('/category/{id}', 'show');
        Route::post('/update-category/{id}', 'update');
        Route::post('/update-category-state/{id}', 'updateState');
        Route::delete('/delete-category/{id}', 'destroy');
    });

    // main Sub Categories Routes ------------

    Route::controller(SubCategoryController::class)->group(function () {
        Route::post('/add-sub-category', 'store');
        Route::post('/sub-categories/search', 'search');
        Route::get('/sub-categories-by-state', 'activeSubCategories');
        Route::get('/sub-category/{id}', 'show');
        Route::post('/update-sub-category/{id}', 'update');
        Route::post('/update-sub-category-state/{id}', 'updateState');
        Route::delete('/delete-sub-category/{id}', 'destroy');
    });

    // Questions Answers Routes --------

    Route::controller(QuestionAnswerController::class)->group(function () {
        Route::get('/all-faqs', 'index');
        Route::post('/add-faq', 'store');
        Route::get('/get-faq/{id}', 'show');
        Route::post('/update-faq/{id}', 'update');
        Route::delete('/delete-faq/{id}', 'destroy');
    });

    // Footer  Links Routes ------------

    Route::controller(FooterLinkController::class)->group(function () {
        Route::post('/add-link', 'store');
        Route::get('/get-link/{id}', 'show');
        Route::post('/update-link/{id}', 'update');
        Route::delete('/delete-link/{id}', 'destroy');
    });

    // privacy policy Routes -----------

    Route::controller(PrivacyPolicyController::class)->group(function () {
        Route::post('/add-user-point', 'store');
        Route::post('/update-user-point/{id}', 'update');
        Route::delete('/user-point/{id}', 'destroy');
    });

    //  TermsCondition Routes ------

    Route::controller(TermsConditionController::class)->group(function () {
        Route::post('/add-user-term', 'store');
        Route::post('/update-user-term/{id}', 'update');
        Route::delete('/user-term/{id}', 'destroy');
    });

    // organiztions TermsCondition Routes ------

    Route::controller(TermsConditionController::class)->group(function () {
        Route::post('/add-oranization-term', 'store');
        Route::post('/update-oranization-term/{id}', 'update');
        Route::delete('/oranization-term/{id}', 'destroy');
    });

    //  Social Contact Info Routes ----

    Route::controller(SocialAccountController::class)->group(function () {
        Route::post('/update-social-contact-info', 'update');
    });

    //  News Letter Routes -----

    Route::controller(MemberController::class)->group(function () {
        Route::get('/members', 'index');
        Route::get('/get-members-emails', 'getMembersEmails');
        Route::delete('/unsubscribe/{id}', 'unsubscribe');
    });

    //  About Details Routes ---

    Route::post('/update-details', [AboutController::class, 'update']);
    Route::post('/update-uploadcooperation-file', [AboutController::class, 'uploadcooperation_pdf']);
    // Route::post('/details', [AboutController::class, 'index']);

    //  keywords Routes ---

    Route::post('/add-keyword', [KeywordController::class, 'store']);
    Route::post('/delete-keyword', [KeywordController::class, 'destroy']);
});

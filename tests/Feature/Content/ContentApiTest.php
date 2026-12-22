<?php

use App\Models\Category;
use App\Models\Keyword;
use App\Models\Member;
use App\Models\QuestionAnswer;
use App\Models\User;

/*
 * The Content REST routes: public reads, admin management under /dashboard, and the old URLs.
 */

function contentCategory(): Category
{
    return Category::forceCreate(['title_en' => 'Health', 'title_ar' => 'صحة', 'image' => 'x.png', 'bg_color' => '#fff', 'icon_name' => 'i', 'is_active' => true]);
}

it('serves the public Content reads at their REST paths', function (string $uri) {
    contentCategory();
    QuestionAnswer::forceCreate(['question' => 'Q', 'answer' => 'A', 'is_visible' => true]);

    $this->getJson($uri)->assertOk();
})->with(['/api/categories/all', '/api/categories/with-sub-categories', '/api/faqs', '/api/footer-lists', '/api/keywords', '/api/user-policies', '/api/user-terms']);

it('subscribes an email at the new and the old URL', function () {
    $this->postJson('/api/members', ['email' => 'a@example.com'])->assertAccepted();
    $this->postJson('/api/subscribe', ['email' => 'b@example.com'])->assertAccepted()->assertHeader('Deprecation', 'true');

    expect(Member::count())->toBe(2);
});

it('lets an admin manage categories and FAQs by REST paths', function () {
    $category = contentCategory();
    $faq = QuestionAnswer::forceCreate(['question' => 'Q', 'answer' => 'A']);
    $admin = actingAsAccount(User::factory()->create(['role' => 'admin']));

    $admin->getJson('/api/dashboard/categories/search?query=Heal')->assertOk()->assertJsonCount(1, 'data');
    $admin->putJson("/api/dashboard/categories/{$category->id}/state", ['is_active' => false])->assertOk();
    $admin->putJson("/api/dashboard/faqs/{$faq->id}", ['question' => 'New Q', 'answer' => 'A'])->assertOk();
    $admin->deleteJson("/api/dashboard/faqs/{$faq->id}")->assertOk();

    expect($category->fresh()->is_active)->toBeFalsy()->and(QuestionAnswer::count())->toBe(0);
});

it('deletes a keyword by path and by the old body-based URL', function () {
    $first = Keyword::create(['title' => 'design']);
    $second = Keyword::create(['title' => 'print']);
    $admin = actingAsAccount(User::factory()->create(['role' => 'admin']));

    $admin->deleteJson("/api/dashboard/keywords/{$first->id}")->assertOk();
    $admin->postJson('/api/delete-keyword', ['keyword_id' => $second->id])->assertOk()->assertHeader('Deprecation', 'true');

    expect(Keyword::count())->toBe(0);
});

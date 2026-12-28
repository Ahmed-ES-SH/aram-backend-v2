<?php

use App\Models\User;

dataset('admin-only routes', [
    'list newsletters' => ['GET', '/api/newsletters'],
    'create newsletter' => ['POST', '/api/newsletters'],
    'send newsletter' => ['POST', '/api/newsletters/1/send'],
    'delete newsletter' => ['DELETE', '/api/newsletters/1'],
    'wallet deposit' => ['POST', '/api/wallet/deposit'],
    'wallet add pending' => ['POST', '/api/wallet/add-pending'],
    'wallet release pending' => ['POST', '/api/wallet/release-pending'],
    'dashboard wallet deposit' => ['POST', '/api/dashboard/wallets/user/1/deposit'],
    'list withdraw requests' => ['GET', '/api/dashboard/withdraw-requests'],
    'approve withdraw request' => ['POST', '/api/dashboard/withdraw-requests/1/approve'],
    'list invoices' => ['GET', '/api/dashboard/invoices'],
    'create currency' => ['POST', '/api/dashboard/currencies'],
    'send SMS' => ['POST', '/api/dashboard/sms'],
    'dashboard numbers' => ['GET', '/api/dashboard/stats'],
    'dashboard charts' => ['GET', '/api/dashboard/charts'],
    'add category' => ['POST', '/api/dashboard/categories'],
    'list FAQs' => ['GET', '/api/dashboard/faqs'],
    'list newsletter members' => ['GET', '/api/dashboard/members'],
    'update site data' => ['PUT', '/api/dashboard/variable-data'],
    'list service orders' => ['GET', '/api/dashboard/service-orders'],
    'list service trackings' => ['GET', '/api/dashboard/service-trackings'],
    'create service category' => ['POST', '/api/dashboard/service-categories'],
    'list form submissions' => ['GET', '/api/dashboard/form-submissions'],
    'create organization' => ['POST', '/api/add-organization'],
]);

it('rejects guests on admin-only routes', function (string $method, string $uri) {
    $this->json($method, $uri)->assertUnauthorized();
})->with('admin-only routes');

it('rejects regular users on admin-only routes', function (string $method, string $uri) {
    actingAsAccount(User::factory()->create())->json($method, $uri)->assertForbidden();
})->with('admin-only routes');

it('lets an admin create a newsletter', function () {
    actingAsAccount(User::factory()->create(['role' => 'admin']))
        ->postJson('/api/newsletters', ['subject' => 'Monthly news', 'content' => 'Hello'])
        ->assertSuccessful();
});

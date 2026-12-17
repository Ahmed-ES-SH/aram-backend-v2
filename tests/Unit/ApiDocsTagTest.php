<?php

use App\Providers\ApiDocsServiceProvider;

it('groups an endpoint under its domain and controller', function (?string $controller, string $tag) {
    expect(ApiDocsServiceProvider::tagFor($controller))->toBe($tag);
})->with([
    'multi-word controller' => ['App\\Http\\Controllers\\Cards\\CardCategoryController', 'Cards / Card Category'],
    'acronym stays whole' => ['App\\Http\\Controllers\\Messaging\\SMSController', 'Messaging / SMS'],
    'closure route' => [null, 'Other'],
]);

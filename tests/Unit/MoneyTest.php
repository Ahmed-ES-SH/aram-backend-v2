<?php

use App\Support\Billing\Money;

it('converts a stored price to the amount Stripe expects', function (string $amount, string $currency, int $minor) {
    expect(Money::toMinor($amount, $currency))->toBe($minor);
})->with([
    'two-decimal price in rials' => ['12.50', 'omr', 12500],
    'half a step rounds up to Stripe\'s 10-baisa step' => ['0.005', 'omr', 10],
    'just under half a step rounds down' => ['0.004', 'omr', 0],
    'third decimal in dollars rounds half up' => ['12.505', 'usd', 1251],
    'zero-decimal currency' => ['7', 'jpy', 7],
]);

it('rounds a computed discount down to an amount Stripe accepts', function (int $minor, string $currency, int $expected) {
    expect(Money::roundDown($minor, $currency))->toBe($expected);
})->with([
    'rials drop the last baisa digit' => [12345, 'omr', 12340],
    'dollars keep every cent' => [12345, 'usd', 12345],
]);

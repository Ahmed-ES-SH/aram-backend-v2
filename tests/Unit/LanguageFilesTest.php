<?php

use Illuminate\Support\Arr;

/*
 * A text that exists in one language only shows its key, or English, to the readers of the other.
 */

it('has every text in English and Arabic', function (string $file) {
    $keys = fn (string $language) => collect(Arr::dot(require dirname(__DIR__, 2)."/lang/{$language}/{$file}"))->keys()->sort()->values()->all();

    expect($keys('ar'))->toBe($keys('en'));
})->with(fn () => collect(glob(dirname(__DIR__, 2).'/lang/en/*.php'))->map(basename(...))
    // Laravel brings the English validation texts, so our English file holds only the changed ones.
    ->reject('validation.php')->values()->all());

<?php

namespace App\Http\Requests\Cards\Concerns;

use App\Http\Requests\Concerns\DecodesJsonFields;

/**
 * Reads `benefits` and `keywords` the same way when a card is created and when it is updated.
 */
trait ReadsCardLists
{
    use DecodesJsonFields;

    protected function prepareCardLists(): void
    {
        $this->decodeJsonFields('benefits', 'keywords');

        if (is_array($this->input('keywords'))) {
            $this->merge(['keywords' => array_map($this->keywordWithId(...), $this->input('keywords'))]);
        }
    }

    /**
     * Older clients name the id `keyword_id` when they create a card.
     */
    private function keywordWithId(mixed $keyword): mixed
    {
        return is_array($keyword) && isset($keyword['keyword_id'])
            ? ['id' => $keyword['keyword_id']]
            : $keyword;
    }
}

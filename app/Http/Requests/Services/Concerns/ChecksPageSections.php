<?php

namespace App\Http\Requests\Services\Concerns;

use App\Models\ServicePage;
use Illuminate\Support\Arr;

/**
 * The problem, solution and CTA sections of a service page. Their text columns take no null, so
 * the request that first adds a section must bring all its texts. Later ones may bring only some.
 */
trait ChecksPageSections
{
    /** Section => its relation on ServicePage. */
    private const TEXT_SECTIONS = ['problem_section' => 'problemSection', 'solution_section' => 'solutionSection', 'cta_section' => 'ctaSection'];

    /**
     * @return array<string, list<string>>
     */
    private function sectionTextRules(?ServicePage $page): array
    {
        $rules = [];

        foreach (['ar', 'en'] as $locale) {
            foreach (['problem_section', 'solution_section'] as $section) {
                $presence = $this->isNewSection($section, $page) ? ['required'] : ['sometimes', 'required'];
                $rules["{$section}.title_{$locale}"] = [...$presence, 'string', 'max:255'];
                $rules["{$section}.subtitle_{$locale}"] = [...$presence, 'string'];
            }

            // The button text may be empty, but the column takes no null.
            $presence = $this->isNewSection('solution_section', $page) ? 'present' : 'sometimes';
            $rules["solution_section.cta_text_{$locale}"] = [$presence, 'string', 'max:100'];

            $presence = $this->isNewSection('cta_section', $page) ? 'required' : 'sometimes';
            $rules["cta_section.testimonial_title_{$locale}"] = [$presence, 'string', 'max:255'];
            $rules["cta_section.cta_title_{$locale}"] = [$presence, 'string', 'max:255'];
            $rules["cta_section.cta_subtitle_{$locale}"] = [$presence, 'string'];
            $rules["cta_section.cta_button1_{$locale}"] = ['nullable', 'string', 'max:100'];
            $rules["cta_section.cta_button2_{$locale}"] = ['nullable', 'string', 'max:100'];
        }

        return array_filter($rules, fn (string $key) => ! empty($this->input(strtok($key, '.'))), ARRAY_FILTER_USE_KEY);
    }

    /**
     * An editor may send a section nobody filled in, with every text blank. That adds no section.
     */
    private function dropBlankNewSections(?ServicePage $page): void
    {
        foreach (array_keys(self::TEXT_SECTIONS) as $section) {
            $content = $this->input($section);

            if (is_array($content) && $this->isNewSection($section, $page) && collect(Arr::dot($content))->every(blank(...))) {
                $this->merge([$section => null]);
            }
        }
    }

    private function isNewSection(string $section, ?ServicePage $page): bool
    {
        return $page?->{self::TEXT_SECTIONS[$section]} === null;
    }
}

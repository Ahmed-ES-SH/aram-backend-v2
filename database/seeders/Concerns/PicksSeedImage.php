<?php

namespace Database\Seeders\Concerns;

trait PicksSeedImage
{
    /**
     * Images under public/ are not in git, so a fresh clone has empty image
     * folders. Seeding still runs then, with URLs that point to this missing file.
     */
    private string $missingSeedImage = 'missing.png';

    private function randomImageName(array $imageNames): string
    {
        if ($imageNames === []) {
            return $this->missingSeedImage;
        }

        return $imageNames[array_rand($imageNames)];
    }
}

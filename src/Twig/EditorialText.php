<?php

namespace App\Twig;

use Symfony\Component\Translation\TranslatorBagInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;

final class EditorialText
{
    public function __construct(private TranslatorInterface $translator, private TranslatorBagInterface $catalogues)
    {
    }

    #[AsTwigFilter('localize')]
    public function translate(?string $source): string
    {
        if (!$source || 'en' !== $this->translator->getLocale()) {
            return $source ?? '';
        }

        return $this->catalogues->getCatalogue('en')->get($source, 'content');
    }

    #[AsTwigFunction('translation_pending')]
    public function pending(array $sources): bool
    {
        if ('en' === $this->translator->getLocale()) {
            foreach ($sources as $source) {
                if ($source && preg_match('/\p{Cyrillic}/u', $source) && !$this->catalogues->getCatalogue('en')->defines($source, 'content')) {
                    return true;
                }
            }
        }

        return false;
    }
}

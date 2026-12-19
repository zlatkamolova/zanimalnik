<?php

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'english_translations')]
final class EnglishTranslation
{
    public function __construct(
        #[ORM\Id, ORM\Column(length: 64)]
        public readonly string $id,
        #[ORM\Column(length: 32)]
        public readonly string $domain,
        #[ORM\Column(type: Types::TEXT)]
        public readonly string $source,
        #[ORM\Column(type: Types::TEXT)]
        public string $translation,
    ) {
    }
}

<?php

namespace App\Entity;

use App\Repository\WallRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A page with public comments that looks like a blog post (see docs/stena-zadanie.md).
 * There may be any number of them; the admin writes them in "Публикации в блога".
 * The address (/blog/2026/11/27/slug/) is made of the publishing date and the slug, so neither changes after creation.
 */
#[ORM\Entity(repositoryClass: WallRepository::class)]
#[ORM\Table(name: 'walls')]
#[UniqueEntity('slug', message: 'Вече има публикация с този адрес.')]
class Wall implements \Stringable, SluggableInterface
{
    public const TIMEZONE = 'Europe/Sofia';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 100, unique: true)]
    #[Assert\Length(max: 100, maxMessage: 'Адресът е твърде дълъг (най-много {{ limit }} знака).')]
    #[Assert\Regex('/^[a-z0-9]+(-[a-z0-9]+)*$/', message: 'Само малки латински букви, цифри и тирета.')]
    private ?string $slug;

    #[ORM\Column(length: 160)]
    #[Assert\NotBlank(message: 'Напишете заглавие.')]
    #[Assert\Length(max: 160, maxMessage: 'Заглавието е твърде дълго (най-много {{ limit }} знака).')]
    private string $title;

    /** Rich text from the admin; sanitized when rendered (app.blog_post). */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $body = null;

    /** Part of the address (/blog/2026/11/27/slug/); never changes after the first day. */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $publishedAt;

    #[ORM\Column(options: ['default' => true])]
    private bool $isVisible = true;

    #[ORM\Column(options: ['default' => true])]
    private bool $isOpen = true;

    #[ORM\Column(options: ['default' => false])]
    private bool $apiEnabled = false;

    /** Without a slug it is made from the title when the post is saved; without a date the post is published now. */
    public function __construct(?string $slug = null, string $title = '', ?\DateTimeImmutable $publishedAt = null)
    {
        $this->slug = $slug;
        $this->title = $title;
        $this->publishedAt = $publishedAt ?? new \DateTimeImmutable();
    }

    public function __toString(): string
    {
        return $this->title;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSlug(): ?string
    {
        return $this->slug;
    }

    public function setSlug(?string $slug): static
    {
        $slug = trim((string) $slug);
        $this->slug = '' === $slug ? null : $slug;

        return $this;
    }

    public function getSlugSource(): string
    {
        return $this->title;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(?string $title): static
    {
        $this->title = trim((string) $title);

        return $this;
    }

    public function getBody(): ?string
    {
        return $this->body;
    }

    public function setBody(?string $body): static
    {
        $body = trim((string) $body);
        $this->body = '' === $body ? null : $body;

        return $this;
    }

    public function getPublishedAt(): \DateTimeImmutable
    {
        return $this->publishedAt;
    }

    public function isVisible(): bool
    {
        return $this->isVisible;
    }

    public function setIsVisible(bool $visible): static
    {
        $this->isVisible = $visible;

        return $this;
    }

    public function isOpen(): bool
    {
        return $this->isOpen;
    }

    public function setIsOpen(bool $isOpen): static
    {
        $this->isOpen = $isOpen;

        return $this;
    }

    public function isApiEnabled(): bool
    {
        return $this->apiEnabled;
    }

    public function setApiEnabled(bool $enabled): static
    {
        $this->apiEnabled = $enabled;

        return $this;
    }

    /**
     * Route parameters of the page: the publishing date in Sofia time plus the slug.
     *
     * @return array{year: string, month: string, day: string, slug: string}
     */
    public function getRouteParams(): array
    {
        $date = $this->publishedAt->setTimezone(new \DateTimeZone(self::TIMEZONE));

        return ['year' => $date->format('Y'), 'month' => $date->format('m'), 'day' => $date->format('d'), 'slug' => (string) $this->slug];
    }
}

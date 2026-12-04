<?php

namespace App\Entity;

use App\Certificate\CertificateDesign;
use App\Certificate\CertificateOrientation;
use App\Certificate\CertificateLegal;
use App\Certificate\CertificateStatus;
use App\Repository\CertificateRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A joke certificate issued by the "Бюро за удостоверения". Created only by App\Certificate\CertificateIssuer.
 * Its number is the id. Nothing about the sender is kept (no address, no browser), except the account
 * of a visitor who was logged in: the certificate is then listed among their own ("Дневник" → "Удостоверения").
 * It is public from the moment it is issued (page /u/{number}, the register) until the administrator
 * hides it. The status is only the advice of the check and never hides anything by itself.
 */
#[ORM\Entity(repositoryClass: CertificateRepository::class)]
#[ORM\Table(name: 'certificates')]
#[ORM\Index(name: 'idx_certificates_status', columns: ['status', 'id'])]
#[ORM\Index(name: 'idx_certificates_public', columns: ['is_hidden', 'id'])]
class Certificate
{
    public const NAME_MAX = 40;
    public const ACTION_MAX = 200;
    public const REASON_MAX = 200;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Opens the owner's private page; never shown publicly. */
    #[ORM\Column(length: 40, options: ['fixed' => true])]
    private string $secret;

    #[ORM\Column(length: self::NAME_MAX)]
    private string $name;

    #[ORM\Column(length: self::ACTION_MAX)]
    private string $action;

    /** The look the visitor chose. */
    #[ORM\Column(length: 20, enumType: CertificateDesign::class)]
    private CertificateDesign $design;

    /** Which way the sheet is turned. */
    #[ORM\Column(length: 20, enumType: CertificateOrientation::class)]
    private CertificateOrientation $orientation;

    /** The solemn text of the institution the visitor chose; null = a certificate without one. */
    #[ORM\Column(length: 20, nullable: true, enumType: CertificateLegal::class)]
    private ?CertificateLegal $legal;

    #[ORM\Column(length: 20, enumType: CertificateStatus::class)]
    private CertificateStatus $status = CertificateStatus::Pending;

    /** Why the check advises so; seen only in the admin. */
    #[ORM\Column(length: self::REASON_MAX, nullable: true)]
    private ?string $verdictReason = null;

    /** Hidden by the administrator: gone from the public page and the register; the owner's page still works. */
    #[ORM\Column]
    private bool $isHidden = false;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $checkedAt = null;

    /** The owner, when they were logged in (or opened the owner's page logged in later). */
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', nullable: true, onDelete: 'SET NULL')]
    private ?User $user = null;

    public function __construct(
        string $name,
        string $action,
        \DateTimeImmutable $createdAt,
        CertificateDesign $design = CertificateDesign::DEFAULT,
        ?CertificateLegal $legal = CertificateLegal::DEFAULT,
        CertificateOrientation $orientation = CertificateOrientation::DEFAULT,
    ) {
        $this->name = $name;
        $this->action = $action;
        $this->design = $design;
        $this->orientation = $orientation;
        $this->legal = $legal;
        $this->createdAt = $createdAt;
        $this->secret = bin2hex(random_bytes(20));
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    /** "000123", as printed after "№". */
    public function getNumber(): string
    {
        return self::formatNumber((int) $this->id);
    }

    public static function formatNumber(int $id): string
    {
        return \sprintf('%06d', $id);
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(?User $user): void
    {
        $this->user = $user;
    }

    public function getSecret(): string
    {
        return $this->secret;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getAction(): string
    {
        return $this->action;
    }

    public function getOrientation(): CertificateOrientation
    {
        return $this->orientation;
    }

    public function getDesign(): CertificateDesign
    {
        return $this->design;
    }

    public function getLegal(): ?CertificateLegal
    {
        return $this->legal;
    }

    public function getStatus(): CertificateStatus
    {
        return $this->status;
    }

    public function isHidden(): bool
    {
        return $this->isHidden;
    }

    public function isPublic(): bool
    {
        return !$this->isHidden;
    }

    /** Only the administrator hides and shows certificates. */
    public function setIsHidden(bool $isHidden): void
    {
        $this->isHidden = $isHidden;
    }

    public function getVerdictReason(): ?string
    {
        return $this->verdictReason;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getCheckedAt(): ?\DateTimeImmutable
    {
        return $this->checkedAt;
    }
}

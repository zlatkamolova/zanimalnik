<?php

namespace App\Entity;

use App\Repository\ErrandAnswerRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * What a person found while doing an errand ("заръка"). Created only by App\Errand\ErrandService.
 *
 * It is never published. It is handed to exactly one other person, the next one who does an errand
 * ($givenAt marks the moment), and in exchange its author gets the note of somebody before them ($gift).
 * The author keeps a private page (id + secret key); for a logged-in author it is also listed in the profile.
 * A note is handed on only after the administrator has approved it. The administrator can also hide a note:
 * a hidden one is not handed on, and one already handed on disappears from the page of the person who got it.
 */
#[ORM\Entity(repositoryClass: ErrandAnswerRepository::class)]
#[ORM\Table(name: 'errand_answers')]
#[ORM\Index(name: 'idx_errand_answers_waiting', columns: ['given_at', 'is_hidden', 'id'])]
#[ORM\Index(name: 'idx_errand_answers_sender', columns: ['ip_hash', 'created_at'])]
class ErrandAnswer
{
    public const ANSWER_MIN = 10;
    public const ANSWER_MAX = 500;
    public const NAME_MAX = 40;

    /** Written by the person in the form on the page. */
    public const VIA_FORM = 'form';
    /** Brought by a program (a "messenger") through /api/bot-speak. */
    public const VIA_API = 'api';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Opens the author's private page; never shown to anybody else. */
    #[ORM\Column(length: 40, options: ['fixed' => true])]
    private string $secret;

    /** Key of the errand in App\Errand\ErrandCatalog. */
    #[ORM\Column(length: 30)]
    private string $task;

    #[ORM\Column(length: self::ANSWER_MAX)]
    private string $answer;

    #[ORM\Column(length: self::NAME_MAX, nullable: true)]
    private ?string $name;

    #[ORM\Column(length: 10)]
    private string $via;

    /**
     * The sender as a hash (App\Wall\WallCommentService::ipHash): for the daily limit and so that nobody gets
     * their own note back. Forgotten (null) after ErrandService::FORGET_SENDER; null also for the site's own notes.
     */
    #[ORM\Column(length: 64, nullable: true, options: ['fixed' => true])]
    private ?string $ipHash;

    /** The author, when they were logged in: the note is then listed in their profile. */
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', nullable: true, onDelete: 'SET NULL')]
    private ?User $user = null;

    /** Read and let through by the administrator; only then can the note be handed on. */
    #[ORM\Column]
    private bool $isApproved = false;

    #[ORM\Column]
    private bool $isHidden = false;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    /** When this note was handed to the next person; null = still waiting. Set once, by ErrandAnswerRepository::claim(). */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $givenAt = null;

    /** The note its author got in exchange; null = there was none waiting, so the site thanked them itself. */
    #[ORM\OneToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(name: 'gift_id', nullable: true, onDelete: 'SET NULL')]
    private ?self $gift = null;

    public function __construct(string $task, string $answer, ?string $name, string $via, ?string $ipHash, \DateTimeImmutable $createdAt)
    {
        $this->task = $task;
        $this->answer = $answer;
        $this->name = $name;
        $this->via = $via;
        $this->ipHash = $ipHash;
        $this->createdAt = $createdAt;
        $this->secret = bin2hex(random_bytes(20));
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSecret(): string
    {
        return $this->secret;
    }

    public function getTask(): string
    {
        return $this->task;
    }

    public function getAnswer(): string
    {
        return $this->answer;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function getVia(): string
    {
        return $this->via;
    }

    public function isViaApi(): bool
    {
        return self::VIA_API === $this->via;
    }

    public function getIpHash(): ?string
    {
        return $this->ipHash;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(?User $user): void
    {
        $this->user = $user;
    }

    public function isApproved(): bool
    {
        return $this->isApproved;
    }

    /** Only the administrator approves notes. */
    public function setIsApproved(bool $isApproved): void
    {
        $this->isApproved = $isApproved;
    }

    public function isHidden(): bool
    {
        return $this->isHidden;
    }

    /** Only the administrator hides and shows notes. */
    public function setIsHidden(bool $isHidden): void
    {
        $this->isHidden = $isHidden;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getGivenAt(): ?\DateTimeImmutable
    {
        return $this->givenAt;
    }

    public function getGift(): ?self
    {
        return $this->gift;
    }

    public function setGift(?self $gift): void
    {
        $this->gift = $gift;
    }

    /** What has become of the note, as its author is told: hidden, pending (not approved yet), waiting or given. */
    public function getState(): string
    {
        return match (true) {
            $this->isHidden => 'hidden',
            null !== $this->givenAt => 'given',
            !$this->isApproved => 'pending',
            default => 'waiting',
        };
    }

    /** The note to show to the author: the gift, unless the administrator has hidden it since. */
    public function getReadableGift(): ?self
    {
        return $this->gift && !$this->gift->isHidden() ? $this->gift : null;
    }
}

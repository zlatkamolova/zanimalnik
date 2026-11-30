<?php

namespace App\Entity;

use App\Entity\Trait\TimestampableTrait;
use App\Repository\JournalEntryRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * One line of a visitor's private journal: "I did this quest on that day" plus a note.
 * The same quest may be logged any number of times. Only the owner sees it, unless they
 * choose to show the note under the quest ($isPublic); the admin can take such a note off the site ($isHidden).
 */
#[ORM\Entity(repositoryClass: JournalEntryRepository::class)]
#[ORM\Table(name: 'journal_entries')]
#[ORM\Index(name: 'idx_journal_user_date', columns: ['user_id', 'completed_on'])]
#[ORM\Index(name: 'idx_journal_public', columns: ['quest_id', 'is_public', 'is_hidden'])]
#[ORM\HasLifecycleCallbacks]
class JournalEntry
{
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'journalEntries')]
    #[ORM\JoinColumn(name: 'user_id', nullable: false, onDelete: 'CASCADE')]
    private ?User $user = null;

    /** Null when the admin deleted the quest later: the entry and its note stay, with the title below. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'quest_id', nullable: true, onDelete: 'SET NULL')]
    private ?Quest $quest = null;

    /** The quest title at the time of writing. */
    #[ORM\Column(length: 160)]
    private string $questTitle = '';

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    #[Assert\NotNull(message: 'Изберете дата.')]
    #[Assert\LessThanOrEqual('today', message: 'Датата не може да е в бъдещето.')]
    private ?\DateTimeImmutable $completedOn = null;

    /** Plain text; line breaks are kept. */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Assert\Length(max: 5000, maxMessage: 'Бележката е твърде дълга (най-много {{ limit }} знака).')]
    private ?string $note = null;

    /** The owner's choice: show this note, its date and their name under the quest. */
    #[ORM\Column(options: ['default' => false])]
    private bool $isPublic = false;

    /** The admin's switch: a public note that is taken off the site. Only the admin changes it. */
    #[ORM\Column(options: ['default' => false])]
    private bool $isHidden = false;

    public function __construct(?User $user = null, ?Quest $quest = null)
    {
        $this->user = $user;
        $this->completedOn = new \DateTimeImmutable('today');
        if ($quest) {
            $this->setQuest($quest);
        }
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function getQuest(): ?Quest
    {
        return $this->quest;
    }

    public function setQuest(Quest $quest): static
    {
        $this->quest = $quest;
        $this->questTitle = $quest->getTitle();

        return $this;
    }

    public function getQuestTitle(): string
    {
        return $this->quest?->getTitle() ?? $this->questTitle;
    }

    public function getCompletedOn(): ?\DateTimeImmutable
    {
        return $this->completedOn;
    }

    public function setCompletedOn(?\DateTimeImmutable $completedOn): static
    {
        $this->completedOn = $completedOn?->setTime(0, 0);

        return $this;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function setNote(?string $note): static
    {
        $note = trim((string) $note);
        $this->note = '' === $note ? null : $note;

        return $this;
    }

    public function isPublic(): bool
    {
        return $this->isPublic;
    }

    public function setIsPublic(bool $isPublic): static
    {
        $this->isPublic = $isPublic;

        return $this;
    }

    public function isHidden(): bool
    {
        return $this->isHidden;
    }

    public function setIsHidden(bool $isHidden): static
    {
        $this->isHidden = $isHidden;

        return $this;
    }

    /** Something to show under the quest: the owner asked for it and there is a note. */
    public function isOfferedToPublic(): bool
    {
        return $this->isPublic && null !== $this->note;
    }

    /** The name next to a public note. Never the e-mail address. */
    public function getPublicAuthor(): string
    {
        return $this->user?->getDisplayName() ?? 'Без име';
    }
}

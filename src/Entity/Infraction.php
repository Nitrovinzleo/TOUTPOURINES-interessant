<?php

namespace App\Entity;

use App\Repository\InfractionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Entité Infraction (Registre des pénalités en points et/ou amendes en euros).
 *
 * [ORAL - Contraintes métier du sujet]
 * 1. Nom de la course (`raceName`) + description (`description`) + date (`infractionDate`).
 * 2. Peut contenir une pénalité en points (`penaltyPoints`), une amende en euros (`fineAmount`), OU les deux.
 * 3. Concerne soit un pilote (`driver`), soit une écurie (`team`), mais jamais les deux en même temps (OU exclusif).
 * 4. "Il est impossible de dépasser 12 points d'infraction" -> contrainte Assert\Range(min: 1, max: 12)
 *    + contrôle dans InfractionService.
 */
#[ORM\Entity(repositoryClass: InfractionRepository::class)]
#[ORM\Table(name: 'infraction')]
class Infraction
{
    public const int MAX_PENALTY_POINTS = 12;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /**
     * Nom du Grand Prix / de la course où l'infraction a été commise.
     */
    #[ORM\Column(length: 150)]
    #[Assert\NotBlank(message: 'Le nom de la course est obligatoire.')]
    #[Assert\Length(
        min: 3,
        max: 150,
        minMessage: 'Le nom de la course doit contenir au moins {{ limit }} caractères.',
        maxMessage: 'Le nom de la course ne peut pas dépasser {{ limit }} caractères.'
    )]
    private ?string $raceName = null;

    /**
     * Description détaillée de l'infraction.
     */
    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank(message: "La description de l'infraction est obligatoire.")]
    private ?string $description = null;

    /**
     * Date et heure de l'infraction (permet aussi le filtrage par date sur GET /api/infractions).
     */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    #[Assert\NotNull(message: "La date de l'infraction est obligatoire.")]
    private ?\DateTimeImmutable $infractionDate = null;

    /**
     * Nombre de points de pénalité (optionnel si une amende est renseignée).
     * [ORAL] Borné entre 1 et 12 : il est impossible de dépasser 12 points d'infraction.
     */
    #[ORM\Column(nullable: true)]
    #[Assert\Range(
        min: 1,
        max: self::MAX_PENALTY_POINTS,
        notInRangeMessage: 'Une pénalité doit être comprise entre {{ min }} et {{ max }} points.'
    )]
    private ?int $penaltyPoints = null;

    /**
     * Montant de l'amende en euros (optionnel si une pénalité en points est renseignée).
     */
    #[ORM\Column(type: Types::FLOAT, nullable: true)]
    #[Assert\Positive(message: "Le montant de l'amende doit être strictement supérieur à 0 €.")]
    private ?float $fineAmount = null;

    /**
     * Pilote sanctionné (nullable car l'infraction peut concerner une écurie à la place).
     */
    #[ORM\ManyToOne(inversedBy: 'infractions')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Driver $driver = null;

    /**
     * Écurie sanctionnée (nullable car l'infraction peut concerner un pilote à la place).
     */
    #[ORM\ManyToOne(inversedBy: 'infractions')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Team $team = null;

    /**
     * Validation croisée exécutée automatiquement par le Validator Symfony.
     *
     * [ORAL - Pourquoi un #[Assert\Callback] ?]
     * Les contraintes simples (#[Assert\NotBlank], #[Assert\Range]) ne vérifient qu'un seul champ.
     * Ici on a deux règles croisées entre plusieurs champs :
     * 1. Au moins une sanction : amende (fineAmount) OU/ET pénalité (penaltyPoints).
     * 2. Cible exclusive (XOR) : pilote OU écurie, pas les deux ni aucun.
     */
    #[Assert\Callback]
    public function validateTargetAndSanction(ExecutionContextInterface $context): void
    {
        if ($this->penaltyPoints === null && $this->fineAmount === null) {
            $context->buildViolation('Une infraction doit comporter au moins une pénalité en points ou une amende en euros.')
                ->atPath('penaltyPoints')
                ->addViolation();
        }

        $hasDriver = $this->driver !== null;
        $hasTeam = $this->team !== null;

        if ($hasDriver === $hasTeam) {
            $context->buildViolation('Une infraction doit cibler soit un pilote, soit une écurie (mais pas les deux en même temps).')
                ->atPath('driver')
                ->addViolation();
        }
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRaceName(): ?string
    {
        return $this->raceName;
    }

    public function setRaceName(string $raceName): static
    {
        $this->raceName = $raceName;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getInfractionDate(): ?\DateTimeImmutable
    {
        return $this->infractionDate;
    }

    public function setInfractionDate(\DateTimeImmutable $infractionDate): static
    {
        $this->infractionDate = $infractionDate;

        return $this;
    }

    public function getPenaltyPoints(): ?int
    {
        return $this->penaltyPoints;
    }

    public function setPenaltyPoints(?int $penaltyPoints): static
    {
        $this->penaltyPoints = $penaltyPoints;

        return $this;
    }

    public function getFineAmount(): ?float
    {
        return $this->fineAmount;
    }

    public function setFineAmount(?float $fineAmount): static
    {
        $this->fineAmount = $fineAmount;

        return $this;
    }

    public function getDriver(): ?Driver
    {
        return $this->driver;
    }

    public function setDriver(?Driver $driver): static
    {
        $this->driver = $driver;

        return $this;
    }

    public function getTeam(): ?Team
    {
        return $this->team;
    }

    public function setTeam(?Team $team): static
    {
        $this->team = $team;

        return $this;
    }
}

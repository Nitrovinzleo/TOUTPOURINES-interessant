<?php

namespace App\Entity;

use App\Repository\DriverRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Entité Driver (Pilote de Formule 1).
 *
 * [ORAL - Pourquoi séparer `role` (titulaire/reserviste) et `status` (actif/suspendu) ?]
 * - `role` indique la place du pilote dans l'écurie ("titulaire" ou "reserviste").
 * - `status` indique s'il est autorisé à courir ("actif" par défaut, passe à "suspendu"
 *   automatiquement via InfractionService dès que `licencePoints < 1`).
 * Séparer les deux évite de perdre l'information "titulaire vs réserviste" quand un pilote est suspendu !
 */
#[ORM\Entity(repositoryClass: DriverRepository::class)]
#[ORM\Table(name: 'driver')]
class Driver
{
    public const string ROLE_STARTER = 'titulaire';
    public const string ROLE_RESERVE = 'reserviste';

    public const string STATUS_ACTIVE = 'actif';
    public const string STATUS_SUSPENDED = 'suspendu';

    public const int DEFAULT_LICENCE_POINTS = 12;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /**
     * Prénom du pilote (consigne : min 3, max 50 caractères).
     */
    #[ORM\Column(length: 50)]
    #[Assert\NotBlank(message: 'Le prénom du pilote est obligatoire.')]
    #[Assert\Length(
        min: 3,
        max: 50,
        minMessage: 'Le prénom doit contenir au moins {{ limit }} caractères.',
        maxMessage: 'Le prénom ne peut pas dépasser {{ limit }} caractères.'
    )]
    private ?string $firstName = null;

    /**
     * Nom de famille du pilote (consigne : min 3, max 150 caractères).
     */
    #[ORM\Column(length: 150)]
    #[Assert\NotBlank(message: 'Le nom du pilote est obligatoire.')]
    #[Assert\Length(
        min: 3,
        max: 150,
        minMessage: 'Le nom doit contenir au moins {{ limit }} caractères.',
        maxMessage: 'Le nom ne peut pas dépasser {{ limit }} caractères.'
    )]
    private ?string $lastName = null;

    /**
     * Points restants sur la super-licence du pilote (entier, 12 par défaut).
     * [ORAL] On borne entre 0 et 12 : un pilote démarre à 12 points et perd des points
     * à chaque pénalité. S'il tombe sous 1 point (donc 0), InfractionService le passe en "suspendu".
     */
    #[ORM\Column(options: ['default' => self::DEFAULT_LICENCE_POINTS])]
    #[Assert\Range(
        min: 0,
        max: self::DEFAULT_LICENCE_POINTS,
        notInRangeMessage: 'Les points sur la licence doivent être compris entre {{ min }} et {{ max }}.'
    )]
    private int $licencePoints = self::DEFAULT_LICENCE_POINTS;

    /**
     * Date à laquelle le pilote a commencé à conduire en Formule 1.
     * [ORAL] On utilise DateTimeImmutable plutôt que DateTime pour éviter toute mutation involontaire.
     */
    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    #[Assert\NotNull(message: 'La date de début en Formule 1 est obligatoire.')]
    private ?\DateTimeImmutable $f1StartDate = null;

    /**
     * Rôle dans l'écurie : "titulaire" ou "reserviste".
     */
    #[ORM\Column(length: 20)]
    #[Assert\Choice(
        choices: [self::ROLE_STARTER, self::ROLE_RESERVE],
        message: 'Le rôle doit être "titulaire" ou "reserviste".'
    )]
    private string $role = self::ROLE_STARTER;

    /**
     * Statut disciplinaire du pilote : "actif" par défaut, "suspendu" si licencePoints < 1.
     */
    #[ORM\Column(length: 20, options: ['default' => self::STATUS_ACTIVE])]
    #[Assert\Choice(
        choices: [self::STATUS_ACTIVE, self::STATUS_SUSPENDED],
        message: 'Le statut doit être "actif" ou "suspendu".'
    )]
    private string $status = self::STATUS_ACTIVE;

    /**
     * Écurie du pilote.
     * [ORAL] Consigne : "Un pilote ne peut courir que pour une seule écurie. Un pilote ne peut pas être sans écurie."
     * -> Relation ManyToOne + JoinColumn(nullable: false) garantit en BDD (NOT NULL)
     * qu'un pilote a toujours EXACTEMENT une écurie.
     */
    #[ORM\ManyToOne(inversedBy: 'drivers')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull(message: 'Un pilote ne peut pas être sans écurie.')]
    private ?Team $team = null;

    /**
     * Historique des infractions infligées à ce pilote.
     *
     * @var Collection<int, Infraction>
     */
    #[ORM\OneToMany(targetEntity: Infraction::class, mappedBy: 'driver')]
    private Collection $infractions;

    public function __construct()
    {
        $this->infractions = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getFirstName(): ?string
    {
        return $this->firstName;
    }

    public function setFirstName(string $firstName): static
    {
        $this->firstName = $firstName;

        return $this;
    }

    public function getLastName(): ?string
    {
        return $this->lastName;
    }

    public function setLastName(string $lastName): static
    {
        $this->lastName = $lastName;

        return $this;
    }

    public function getLicencePoints(): int
    {
        return $this->licencePoints;
    }

    public function setLicencePoints(int $licencePoints): static
    {
        $this->licencePoints = $licencePoints;

        return $this;
    }

    public function getF1StartDate(): ?\DateTimeImmutable
    {
        return $this->f1StartDate;
    }

    public function setF1StartDate(\DateTimeImmutable $f1StartDate): static
    {
        $this->f1StartDate = $f1StartDate;

        return $this;
    }

    public function getRole(): string
    {
        return $this->role;
    }

    public function setRole(string $role): static
    {
        $this->role = $role;

        return $this;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): static
    {
        $this->status = $status;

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

    /**
     * @return Collection<int, Infraction>
     */
    public function getInfractions(): Collection
    {
        return $this->infractions;
    }
}

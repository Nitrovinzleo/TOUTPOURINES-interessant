<?php

namespace App\Entity;

use App\Repository\TeamRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Entité Team (Écurie de Formule 1).
 *
 * [ORAL - Règles métier du sujet couvertes par cette entité]
 * 1. Nom spécifique entre 3 et 100 caractères (unique en base).
 * 2. Possède obligatoirement un moteur (`engine`, ManyToOne, nullable: false).
 * 3. Possède au maximum 3 pilotes (`MAX_DRIVERS = 3`), dont 2 titulaires maximum (`MAX_STARTERS = 2`),
 *    le 3e étant réserviste. Ces règles sont contrôlées par le service TeamDriverService.
 */
#[ORM\Entity(repositoryClass: TeamRepository::class)]
#[ORM\Table(name: 'team')]
class Team
{
    // [ORAL] Constantes métier directement liées à la consigne :
    // "3 pilotes par écurie. Il est impossible d'en avoir plus de 3 et seul 2 peuvent être titulaires."
    public const int MAX_DRIVERS = 3;
    public const int MAX_STARTERS = 2;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /**
     * Nom unique de l'écurie (3 à 100 caractères).
     */
    #[ORM\Column(length: 100, unique: true)]
    #[Assert\NotBlank(message: "Le nom de l'écurie est obligatoire.")]
    #[Assert\Length(
        min: 3,
        max: 100,
        minMessage: "Le nom de l'écurie doit contenir au moins {{ limit }} caractères.",
        maxMessage: "Le nom de l'écurie ne peut pas dépasser {{ limit }} caractères."
    )]
    private ?string $name = null;

    /**
     * Moteur associé à l'écurie.
     * [ORAL] `ManyToOne` + `nullable: false` garantit au niveau SQL (NOT NULL + FOREIGN KEY)
     * qu'aucune écurie ne peut exister sans moteur.
     */
    #[ORM\ManyToOne(inversedBy: 'teams')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull(message: "Une écurie doit obligatoirement posséder un moteur.")]
    private ?Engine $engine = null;

    /**
     * Pilotes appartenant à cette écurie (max 3 dont max 2 titulaires).
     *
     * @var Collection<int, Driver>
     */
    #[ORM\OneToMany(targetEntity: Driver::class, mappedBy: 'team')]
    private Collection $drivers;

    /**
     * Infractions infligées directement à l'écurie (amendes et/ou pénalités constructeur).
     *
     * @var Collection<int, Infraction>
     */
    #[ORM\OneToMany(targetEntity: Infraction::class, mappedBy: 'team')]
    private Collection $infractions;

    public function __construct()
    {
        $this->drivers = new ArrayCollection();
        $this->infractions = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getEngine(): ?Engine
    {
        return $this->engine;
    }

    public function setEngine(?Engine $engine): static
    {
        $this->engine = $engine;

        return $this;
    }

    /**
     * @return Collection<int, Driver>
     */
    public function getDrivers(): Collection
    {
        return $this->drivers;
    }

    public function addDriver(Driver $driver): static
    {
        if (!$this->drivers->contains($driver)) {
            $this->drivers->add($driver);
            $driver->setTeam($this);
        }

        return $this;
    }

    public function removeDriver(Driver $driver): static
    {
        $this->drivers->removeElement($driver);

        return $this;
    }

    /**
     * Compte le nombre actuel de pilotes titulaires dans l'écurie.
     * [ORAL] Utile pour vérifier la limite de 2 titulaires maximum.
     */
    public function countStarters(): int
    {
        $count = 0;
        foreach ($this->drivers as $driver) {
            if ($driver->getRole() === Driver::ROLE_STARTER) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * @return Collection<int, Infraction>
     */
    public function getInfractions(): Collection
    {
        return $this->infractions;
    }
}

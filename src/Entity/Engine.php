<?php

namespace App\Entity;

use App\Repository\EngineRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Entité Engine (Moteur).
 *
 * [ORAL - Pourquoi une entité séparée Engine ?]
 * Consigne : "Chaque écurie possède un moteur qui est d'une marque spécifique
 * (longueur max 100, longueur min 3), seul le nom de la marque nous importe."
 * Créer une table dédiée `engine` évite la duplication de texte (normalisation 3NF) :
 * plusieurs écuries peuvent partager le même motoriste (ex: Mercedes motorise Mercedes-AMG,
 * McLaren et Aston Martin) via une relation ManyToOne côté Team -> OneToMany côté Engine.
 */
#[ORM\Entity(repositoryClass: EngineRepository::class)]
#[ORM\Table(name: 'engine')]
class Engine
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /**
     * Nom de la marque du moteur (unique en base, entre 3 et 100 caractères).
     * [ORAL] `unique: true` empêche de créer deux fois la même marque (ex: deux lignes "Ferrari").
     */
    #[ORM\Column(length: 100, unique: true)]
    #[Assert\NotBlank(message: 'La marque du moteur est obligatoire.')]
    #[Assert\Length(
        min: 3,
        max: 100,
        minMessage: 'La marque du moteur doit contenir au moins {{ limit }} caractères.',
        maxMessage: 'La marque du moteur ne peut pas dépasser {{ limit }} caractères.'
    )]
    private ?string $brand = null;

    /**
     * Liste des écuries qui utilisent cette marque de moteur (côté inverse de la relation).
     *
     * @var Collection<int, Team>
     */
    #[ORM\OneToMany(targetEntity: Team::class, mappedBy: 'engine')]
    private Collection $teams;

    public function __construct()
    {
        // [ORAL] Doctrine exige d'initialiser chaque Collection dans le constructeur avec ArrayCollection.
        $this->teams = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getBrand(): ?string
    {
        return $this->brand;
    }

    public function setBrand(string $brand): static
    {
        $this->brand = $brand;

        return $this;
    }

    /**
     * @return Collection<int, Team>
     */
    public function getTeams(): Collection
    {
        return $this->teams;
    }

    public function addTeam(Team $team): static
    {
        if (!$this->teams->contains($team)) {
            $this->teams->add($team);
            $team->setEngine($this);
        }

        return $this;
    }

    public function removeTeam(Team $team): static
    {
        $this->teams->removeElement($team);

        return $this;
    }
}

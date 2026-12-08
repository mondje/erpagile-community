<?php

namespace App\Entity;

use App\Shared\Behavior\BelongsToCompany;
use App\Shared\Behavior\BlamableEntity;
use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Serializer\Annotation as Serializer;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Table(name: 'departments')]
#[ORM\Entity]
#[UniqueEntity(fields: ['name', 'company'], message: 'department.name.already_used', errorPath: '[name]', ignoreNull: false, groups: ['Create', 'Update'])]
class Department
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;
    use BelongsToCompany;

    #[ORM\ManyToOne(targetEntity: User::class, fetch: 'EXTRA_LAZY')]
    #[ORM\JoinColumn(name: 'manager_id', referencedColumnName: 'id', nullable: false)]
    #[Serializer\Groups(['summary', 'details'])]
    #[Serializer\SerializedName('manager')]
    protected User $manager;

    #[ORM\Column(type: 'string', length: 255)]
    #[Assert\NotNull(message: 'department.name.required', groups: ['Default'])]
    #[Serializer\Groups(['summary', 'details'])]
    protected string $name;

    #[ORM\Column(type: 'text', nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?string $description = null;

    #[ORM\Column(type: 'integer', nullable: true, options: ['default' => 0])]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?int $employeesCount = null;

    public function getManager(): User
    {
        return $this->manager;
    }

    public function setManager(User $manager): self
    {
        $this->manager = $manager;

        return $this;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): self
    {
        $this->name = $name;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): self
    {
        $this->description = $description;

        return $this;
    }

    public function getEmployeesCount(): ?int
    {
        return $this->employeesCount;
    }

    public function setEmployeesCount(?int $employeesCount): self
    {
        $this->employeesCount = $employeesCount;

        return $this;
    }

    public function incrementEmployeesCount(): void
    {
        $this->employeesCount = ($this->employeesCount ?? 0) + 1;
    }

    public function decrementEmployeesCount(): void
    {
        $this->employeesCount = max(0, ($this->employeesCount ?? 0) - 1);
    }
}

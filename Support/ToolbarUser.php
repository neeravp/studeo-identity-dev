<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Support;

/**
 * One line of the toolbar's list: who it is, how the toolbar names the kind of user, and the roles of the user.
 */
final readonly class ToolbarUser
{
    /**
     * @param  list<string>  $roles  the slugs of the roles the user holds
     */
    public function __construct(
        public string $who,
        public string $name,
        public string $email,
        public string $label,
        public array $roles,
    ) {}

    /**
     * @return array{who: string, name: string, email: string, label: string, roles: list<string>}
     */
    public function toArray(): array
    {
        return ['who' => $this->who, 'name' => $this->name, 'email' => $this->email, 'label' => $this->label, 'roles' => $this->roles];
    }
}

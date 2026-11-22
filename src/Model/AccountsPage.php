<?php

declare(strict_types=1);

namespace PharmaFlow\Model;

/** S5: one page of user accounts, the wards for the ward filter, and the filter as applied. */
final class AccountsPage
{
    /**
     * @param Page<User> $page
     * @param list<Ward> $wards
     * @param UserFilter $filter an unknown ward is already counted as All
     */
    public function __construct(public readonly Page $page, public readonly array $wards, public readonly UserFilter $filter)
    {
    }
}

<?php

namespace Wexample\SymfonyUserDs\Service;

use Wexample\SymfonyDesignSystem\Interface\RouteGroupVoterInterface;
use Wexample\SymfonyUser\Routing\UserRoute;
use Wexample\SymfonyUser\Service\AccountAdministrationService;

/**
 * Leaves the accounts out of every menu of whoever may not administer them: the
 * page is behind a role the application may leave unset, which no attribute of
 * its controller can name.
 */
final readonly class AccountsRouteVoter implements RouteGroupVoterInterface
{
    public function __construct(
        private AccountAdministrationService $administration,
    ) {
    }

    public function excludes(string $route): bool
    {
        return UserRoute::ACCOUNTS === $route && ! $this->administration->canAdminister();
    }
}

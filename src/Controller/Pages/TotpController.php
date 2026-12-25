<?php

namespace Wexample\SymfonyUserDs\Controller\Pages;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Wexample\SymfonyAi\Attribute\AgentRoute;
use Wexample\SymfonyHelpers\Attribute\RouteDescription;
use Wexample\SymfonyLoader\Controller\AbstractPagesController;
use Wexample\SymfonyUser\Controller\TotpBackupCodesController;
use Wexample\SymfonyUser\Controller\WebauthnController;
use Wexample\SymfonyUser\Entity\AbstractUser;
use Wexample\SymfonyUser\Routing\UserRoute;
use Wexample\SymfonyUser\Service\FormProcessor\TotpDisableFormProcessor;
use Wexample\SymfonyUser\Service\TotpService;
use Wexample\SymfonyUser\Service\TwoFactorPolicyService;
use Wexample\SymfonyUser\Service\WebauthnService;
use Wexample\SymfonyUserDs\Traits\SymfonyUserDsBundleClassTrait;

/**
 * The authenticator app of the signed-in user: get backup codes, turn it off.
 * New codes are made by TotpBackupCodesController, in symfony-user.
 * Setting it up is a tunnel of its own (TotpSetupTunnelController).
 */
#[Route(path: '/account/authenticator', options: UserRoute::OPTIONS_NOINDEX)]
#[IsGranted('IS_AUTHENTICATED')]
final class TotpController extends AbstractPagesController
{
    use SymfonyUserDsBundleClassTrait;

    #[AgentRoute]
    #[RouteDescription('The user\'s authenticator app, for two-step sign in.')]
    #[Route(path: '', name: UserRoute::TOTP)]
    public function index(
        TwoFactorPolicyService $policy,
        TotpDisableFormProcessor $disableFormProcessor,
        WebauthnService $webauthn
    ): Response {
        $user = $this->getAbstractUser();
        $required = $policy->requiresApp($user);

        // Devices allowed: the page offers both ways, the app and the devices,
        // whether either is there yet — a role that must have one chooses.
        if ($webauthn->isEnabled()) {
            $app = $user->isTotpAuthenticationEnabled();

            return $this->renderPage('index', [
                'enabled' => $app,
                'required' => ! $policy->mayDisableApp($user),
                'held' => $policy->mustSetAppUp($user),
                'backup_codes_count' => $user->countBackupCodes(),
                'totp_disable_form' => $app && $policy->mayDisableApp($user) ? $disableFormProcessor->createForm()->createView() : null,
                'devices' => $webauthn->getCredentials($user),
                'may_remove_device' => $webauthn->canRemove($user),
                'device_csrf_token_id' => WebauthnController::CSRF_TOKEN_ID,
                'backup_codes_csrf_token_id' => TotpBackupCodesController::CSRF_TOKEN_ID,
            ]);
        }

        if ($user->isTotpAuthenticationEnabled()) {
            return $this->renderPage('index', [
                'enabled' => true,
                'required' => $required,
                'backup_codes_count' => $user->countBackupCodes(),
                'totp_disable_form' => $required ? null : $disableFormProcessor->createForm()->createView(),
                'backup_codes_csrf_token_id' => TotpBackupCodesController::CSRF_TOKEN_ID,
            ]);
        }

        // Not set up yet: the setup tunnel, step by step.
        return $this->redirectToRoute(UserRoute::TOTP_SETUP);
    }

    /**
     * Shown once: the codes are not kept in clear anywhere.
     */
    #[Route(path: '/backup-codes', name: UserRoute::TOTP_BACKUP_CODES)]
    public function backupCodes(TotpService $totpService): Response
    {
        if (! $codes = $totpService->pullNewBackupCodes()) {
            return $this->redirectToRoute(UserRoute::TOTP);
        }

        return $this->renderPage('backup_codes', ['codes' => $codes]);
    }


    private function getAbstractUser(): AbstractUser
    {
        $user = $this->getUser();

        if (! $user instanceof AbstractUser) {
            throw $this->createAccessDeniedException();
        }

        return $user;
    }
}

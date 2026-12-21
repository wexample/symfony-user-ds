<?php

namespace Wexample\SymfonyUserDs\Controller\Pages;

use Scheb\TwoFactorBundle\Security\Authentication\Token\TwoFactorTokenInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Wexample\SymfonyLoader\Controller\AbstractPagesController;
use Wexample\SymfonyUser\Controller\TwoFactorSkipController;
use Wexample\SymfonyUser\Entity\AbstractUser;
use Wexample\SymfonyUser\Form\TwoFactorCodeForm;
use Wexample\SymfonyUser\Routing\UserRoute;
use Wexample\SymfonyUser\Security\TwoFactor\WebauthnTwoFactorProvider;
use Wexample\SymfonyUser\Service\ActivationProgressService;
use Wexample\SymfonyUser\Service\FormProcessor\TwoFactorCodeFormProcessor;
use Wexample\SymfonyUser\Service\TwoFactorCodeService;
use Wexample\SymfonyUserDs\Traits\SymfonyUserDsBundleClassTrait;

/**
 * The `auth_form_path` of the firewall: where a login waits for its code.
 */
#[Route(path: '/login/2fa', options: UserRoute::OPTIONS_NOINDEX)]
final class TwoFactorController extends AbstractPagesController
{
    use SymfonyUserDsBundleClassTrait;

    #[Route(path: '', name: UserRoute::TWO_FACTOR)]
    public function form(
        Request $request,
        TokenStorageInterface $tokenStorage,
        TwoFactorCodeFormProcessor $formProcessor,
        TwoFactorCodeService $codeService,
        ActivationProgressService $activationProgress
    ): Response {
        if (! $user = $this->getPendingUser($tokenStorage)) {
            return $this->redirectToRoute(UserRoute::LOGIN);
        }

        $token = $tokenStorage->getToken();
        $providers = $token->getTwoFactorProviders();

        // A device first, when the account added one: a touch rather than a
        // code to read and type. The visitor may ask for the app instead.
        $method = $request->query->get('method');
        $method = in_array($method, $providers, true)
            ? $method
            : (in_array(WebauthnTwoFactorProvider::NAME, $providers, true) && ! $request->query->has('method') ? WebauthnTwoFactorProvider::NAME : null);

        if ($method && $method !== $token->getCurrentTwoFactorProvider()) {
            $token->preferTwoFactorProvider($method);
        }

        $backupCode = $request->query->getBoolean('backup');
        $current = $token->getCurrentTwoFactorProvider();
        $form = $formProcessor->createForm(null, [
            TwoFactorCodeForm::OPTION_BACKUP_CODE => $backupCode,
            TwoFactorCodeForm::OPTION_DEVICE => ! $backupCode && $current === WebauthnTwoFactorProvider::NAME,
        ]);

        if ($request->query->has('failed')) {
            $formProcessor->addFailure($form, $codeService->getLastFailure());
        }

        return $this->renderPage('index', [
            'email' => $user->getEmail(),
            'method' => $backupCode ? 'backup_code' : $current,
            // The other ways the account has, to switch to.
            'has_app' => in_array('totp', $providers, true),
            'has_device' => in_array(WebauthnTwoFactorProvider::NAME, $providers, true),
            'has_backup_codes' => $user->countBackupCodes() > 0,
            'resend_wait' => $codeService->getResendWait(),
            'two_factor_code_form' => $form->createView(),
            'activation_steps' => $activationProgress->steps(ActivationProgressService::STEP_CODE),
            'skip_url' => $this->getSkipUrl(),
        ]);
    }

    /**
     * Going on without the code, in development alone: the route exists
     * nowhere else (TwoFactorSkipController), and the page offers nothing.
     */
    private function getSkipUrl(): ?string
    {
        try {
            return $this->generateUrl(UserRoute::TWO_FACTOR_SKIP, [
                '_token' => $this->container->get('security.csrf.token_manager')->getToken(TwoFactorSkipController::CSRF_TOKEN_ID)->getValue(),
            ]);
        } catch (RouteNotFoundException) {
            return null;
        }
    }


    private function getPendingUser(TokenStorageInterface $tokenStorage): ?AbstractUser
    {
        $token = $tokenStorage->getToken();
        $user = $token instanceof TwoFactorTokenInterface ? $token->getUser() : null;

        return $user instanceof AbstractUser ? $user : null;
    }
}

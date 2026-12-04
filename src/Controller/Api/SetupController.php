<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Dto\Api\SetupDomainPayload;
use App\Dto\Api\SetupDomainResult;
use App\Dto\Api\SetupLanguagePayload;
use App\Dto\Api\SetupState;
use App\Dto\Api\UserPayload;
use App\Enum\Language;
use App\Enum\SystemConfigKey;
use App\Enum\UserRole;
use App\Repository\UserRepository;
use App\Service\DomainVerifier;
use App\Service\SystemConfigStore;
use App\Service\UserAccounts;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/setup')]
class SetupController extends AbstractController
{
    public function __construct(
        private readonly SystemConfigStore $config,
        private readonly UserRepository $users,
        private readonly DomainVerifier $domainVerifier,
        private readonly UserAccounts $accounts,
        private readonly LockFactory $lockFactory,
        private readonly Security $security,
    ) {}

    #[Route('', methods: ['GET'])]
    public function show(Request $request): JsonResponse
    {
        $this->denyUnlessSetupOpen();

        return $this->json(new SetupState(
            $request->getLocale(),
            array_map(
                fn (Language $language) => ['code' => $language->value, 'name' => $language->nativeName()],
                Language::cases(),
            ),
            $this->config->get(SystemConfigKey::Domain) ?? $request->getHost(),
        ));
    }

    #[Route('/language', methods: ['PUT'])]
    public function language(#[MapRequestPayload] SetupLanguagePayload $payload): JsonResponse
    {
        $this->denyUnlessSetupOpen();

        $this->config->set(SystemConfigKey::Locale, $payload->language->value);

        return $this->json(null, 204);
    }

    #[Route('/domain', methods: ['PUT'])]
    public function domain(#[MapRequestPayload] SetupDomainPayload $payload): JsonResponse
    {
        $this->denyUnlessSetupOpen();

        $domain = strtolower($payload->domain);
        $this->config->set(SystemConfigKey::Domain, $domain);

        return $this->json(new SetupDomainResult($this->domainVerifier->verify($domain)));
    }

    #[Route('/domain/verify/{token}', name: 'setup_domain_verify', methods: ['GET'])]
    public function verifyDomain(string $token): JsonResponse
    {
        $this->denyUnlessSetupOpen();

        if (!$this->domainVerifier->isValidToken($token)) {
            throw $this->createNotFoundException();
        }

        return $this->json(null, 204);
    }

    #[Route('/admin', methods: ['POST'])]
    public function admin(#[MapRequestPayload(validationGroups: ['Default', 'create'])] UserPayload $payload): JsonResponse
    {
        $lock = $this->lockFactory->createLock('setup-admin');
        $lock->acquire(true);

        try {
            $this->denyUnlessSetupOpen();

            $admin = $this->accounts->create(new UserPayload($payload->name, $payload->login, UserRole::Admin, $payload->password));
        } finally {
            $lock->release();
        }

        $this->security->login($admin, 'form_login', 'main');

        return $this->json(null, 204);
    }

    private function denyUnlessSetupOpen(): void
    {
        if ($this->users->hasAny()) {
            throw $this->createNotFoundException();
        }
    }
}

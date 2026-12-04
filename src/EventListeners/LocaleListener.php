<?php

declare(strict_types=1);

namespace App\EventListeners;

use App\Enum\Language;
use App\Enum\SystemConfigKey;
use App\Service\SystemConfigStore;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;

#[AsEventListener(priority: 20)]
class LocaleListener
{
    public function __construct(
        private readonly SystemConfigStore $config,
    ) {}

    public function __invoke(RequestEvent $event): void
    {
        $language = Language::tryFrom((string) $this->config->get(SystemConfigKey::Locale));

        if ($language !== null) {
            $event->getRequest()->setLocale($language->value);
        }
    }
}

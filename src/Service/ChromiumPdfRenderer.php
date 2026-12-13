<?php

declare(strict_types=1);

namespace App\Service;

use HeadlessChromium\BrowserFactory;
use HeadlessChromium\Page;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class ChromiumPdfRenderer implements PdfRenderer
{
    public function __construct(
        #[Autowire(env: 'CHROMIUM_BINARY')]
        private readonly string $chromium,
        #[Autowire(env: 'CHROMIUM_HOST_RULES')]
        private readonly string $hostRules,
        private readonly int $timeout = 30_000,
    ) {}

    public function render(string $url): string
    {
        $browser = (new BrowserFactory($this->chromium))->createBrowser([
            'noSandbox' => true,
            'startupTimeout' => (int) ceil($this->timeout / 1000),
            'sendSyncDefaultTimeout' => $this->timeout,
            'customFlags' => array_values(array_filter([
                '--disable-gpu',
                '--disable-dev-shm-usage',
                '--log-level=3',
                $this->hostRules !== '' ? '--host-resolver-rules='.$this->hostRules : null,
            ])),
        ]);

        try {
            $page = $browser->createPage();
            $page->navigate($url)->waitForNavigation(Page::LOAD, $this->timeout);
            $page->waitUntilContainsElement('body[data-ready]', $this->timeout);

            return (string) base64_decode($page->pdf(['preferCSSPageSize' => true])->getBase64($this->timeout), true);
        } finally {
            $browser->close();
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Double;

use App\Ai\AiPlatformFactory;
use App\Enum\AiProvider;
use Symfony\AI\Platform\Model;
use Symfony\AI\Platform\ModelCatalog\FallbackModelCatalog;
use Symfony\AI\Platform\PlatformInterface;
use Symfony\AI\Platform\Result\ResultInterface;
use Symfony\AI\Platform\Test\MockPlatformFactory;

/**
 * A platform answering with a scripted closure, which receives the request payload of every model call.
 */
final class FakeAiPlatformFactory implements AiPlatformFactory
{
    /** @var ?\Closure(array<mixed>): (ResultInterface|string) */
    public static ?\Closure $script = null;

    /** @var list<array{provider: AiProvider, apiKey: string, model: string, input: array<mixed>}> */
    public static array $calls = [];

    public function create(AiProvider $provider, #[\SensitiveParameter] string $apiKey): PlatformInterface
    {
        return MockPlatformFactory::createPlatform(
            static function (Model $model, array|string|object $input) use ($provider, $apiKey): ResultInterface|string {
                $input = json_decode(json_encode($input, \JSON_THROW_ON_ERROR), true, flags: \JSON_THROW_ON_ERROR);
                self::$calls[] = ['provider' => $provider, 'apiKey' => $apiKey, 'model' => $model->getName(), 'input' => $input];

                return (self::$script ?? static fn () => 'OK')($input);
            },
            new FallbackModelCatalog(),
        );
    }

    public static function reset(): void
    {
        self::$script = null;
        self::$calls = [];
    }
}

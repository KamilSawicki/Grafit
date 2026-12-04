<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\SystemConfig;
use App\Enum\SystemConfigKey;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Cache\CacheInterface;

class SystemConfigStore
{
    private const string CACHE_KEY = 'system_config';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly CacheInterface $cache,
    ) {}

    public function get(SystemConfigKey $key): ?string
    {
        return $this->all()[$key->value] ?? null;
    }

    public function set(SystemConfigKey $key, string $value): void
    {
        $config = $this->em->find(SystemConfig::class, $key->value);

        if ($config === null) {
            $config = new SystemConfig();
            $config->key = $key->value;
            $this->em->persist($config);
        }

        $config->value = $value;
        $this->em->flush();
        $this->cache->delete(self::CACHE_KEY);
    }

    /**
     * @return array<string, string>
     */
    private function all(): array
    {
        return $this->cache->get(self::CACHE_KEY, function (): array {
            $values = [];
            foreach ($this->em->getRepository(SystemConfig::class)->findAll() as $config) {
                $values[$config->key] = $config->value;
            }

            return $values;
        });
    }
}

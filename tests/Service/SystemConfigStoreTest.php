<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\SystemConfig;
use App\Enum\SystemConfigKey;
use App\Service\SystemConfigStore;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class SystemConfigStoreTest extends KernelTestCase
{
    public function testReadsValuesFromCacheUntilOneIsSet(): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $store = static::getContainer()->get(SystemConfigStore::class);
        $this->purge($em);

        self::assertNull($store->get(SystemConfigKey::Domain));

        $store->set(SystemConfigKey::Domain, 'one.example.com');
        self::assertSame('one.example.com', $store->get(SystemConfigKey::Domain));

        $em->createQuery('UPDATE '.SystemConfig::class." c SET c.value = 'changed.example.com' WHERE c.key = 'domain'")->execute();
        $em->clear();
        self::assertSame('one.example.com', $store->get(SystemConfigKey::Domain));

        $store->set(SystemConfigKey::Locale, 'en');
        self::assertSame('changed.example.com', $store->get(SystemConfigKey::Domain));
        self::assertSame('en', $store->get(SystemConfigKey::Locale));

        $this->purge($em);
    }

    private function purge(EntityManagerInterface $em): void
    {
        $em->createQuery('DELETE FROM '.SystemConfig::class.' c WHERE c.key IN (:keys)')->setParameter('keys', ['locale', 'domain'])->execute();
    }
}

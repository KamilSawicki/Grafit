<?php

declare(strict_types=1);

namespace App\Tests\Controller\Api;

use App\Entity\SystemConfig;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class SystemCssControllerTest extends WebTestCase
{
    public function testEveryoneReadsAndOnlyAdminEdits(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $this->purge($em);

        $user = (new User())->setLogin('css-user')->setName('CSS User')->setPassword('unused');
        $admin = (new User())->setLogin('css-admin')->setName('CSS Admin')->setRoles(['ROLE_ADMIN'])->setPassword('unused');
        $em->persist($user);
        $em->persist($admin);
        $em->flush();

        $client->loginUser($user);
        $client->jsonRequest('GET', '/api/system-css');
        self::assertResponseIsSuccessful();
        self::assertSame(['css' => ''], json_decode((string) $client->getResponse()->getContent(), true));

        $client->jsonRequest('PUT', '/api/system-css', ['css' => 'p {}']);
        self::assertResponseStatusCodeSame(403);

        $client->loginUser($admin);
        $client->jsonRequest('PUT', '/api/system-css', ['css' => 'h1 { color: red; }']);
        self::assertResponseIsSuccessful();

        $client->loginUser($user);
        $client->jsonRequest('GET', '/api/system-css');
        self::assertSame(['css' => 'h1 { color: red; }'], json_decode((string) $client->getResponse()->getContent(), true));
    }

    protected function tearDown(): void
    {
        $this->purge(static::getContainer()->get(EntityManagerInterface::class));
        parent::tearDown();
    }

    private function purge(EntityManagerInterface $em): void
    {
        $em->createQuery('DELETE FROM '.SystemConfig::class)->execute();
        $em->createQuery('DELETE FROM '.User::class.' u WHERE u.login IN (:u)')->setParameter('u', ['css-user', 'css-admin'])->execute();
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Controller\Api;

use App\Entity\User;
use App\Entity\UserCss;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class UserCssControllerTest extends WebTestCase
{
    public function testShowAndEditOwnCss(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $this->purge($em);

        $user = (new User())->setLogin('css-test')->setName('CSS Test')->setPassword('unused');
        $em->persist($user);
        $em->flush();
        $client->loginUser($user);

        $client->jsonRequest('GET', '/api/user-css');
        self::assertResponseIsSuccessful();
        self::assertSame(['css' => ''], json_decode((string) $client->getResponse()->getContent(), true));

        $client->jsonRequest('PUT', '/api/user-css', ['css' => 'h1 { color: red; }']);
        self::assertResponseIsSuccessful();
        $client->jsonRequest('PUT', '/api/user-css', ['css' => 'h2 { color: blue; }']);
        self::assertResponseIsSuccessful();

        $client->jsonRequest('GET', '/api/user-css');
        self::assertSame(['css' => 'h2 { color: blue; }'], json_decode((string) $client->getResponse()->getContent(), true));
        self::assertSame(1, $em->getRepository(UserCss::class)->count([]));
    }

    protected function tearDown(): void
    {
        $this->purge(static::getContainer()->get(EntityManagerInterface::class));
        parent::tearDown();
    }

    private function purge(EntityManagerInterface $em): void
    {
        $em->createQuery('DELETE FROM '.UserCss::class)->execute();
        $em->createQuery('DELETE FROM '.User::class.' u WHERE u.login = :login')->setParameter('login', 'css-test')->execute();
    }
}

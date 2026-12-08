<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use League\Bundle\OAuth2ServerBundle\Converter\UserConverterInterface;
use League\Bundle\OAuth2ServerBundle\Entity\User as LeagueUser;
use League\OAuth2\Server\Entities\UserEntityInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\Security\Core\User\UserInterface;

#[AsAlias(UserConverterInterface::class)]
final class OAuthUserConverter implements UserConverterInterface
{
    public function toLeague(UserInterface $user): UserEntityInterface
    {
        if (!$user instanceof User) {
            throw new \LogicException('OAuth tokens can only be issued to application users.');
        }

        $entity = new LeagueUser();
        $entity->setIdentifier((string) $user->getId());

        return $entity;
    }
}

<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Validator\Constraint;

#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_PARAMETER)]
final class RedirectUri extends Constraint
{
    public string $message = 'oauth_client.redirect_uri.invalid';
}

<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

final class RedirectUriValidator extends ConstraintValidator
{
    private const array LOOPBACK_HOSTS = ['localhost', '127.0.0.1', '[::1]'];

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof RedirectUri) {
            throw new UnexpectedTypeException($constraint, RedirectUri::class);
        }

        if ($value === null || $value === '') {
            return;
        }

        if (!\is_string($value) || !$this->isAllowed($value)) {
            $this->context->buildViolation($constraint->message)
                ->setParameter('{uri}', $this->formatValue($value))
                ->addViolation();
        }
    }

    private function isAllowed(string $uri): bool
    {
        if (preg_match('/\s/', $uri) === 1 || filter_var($uri, \FILTER_VALIDATE_URL) === false) {
            return false;
        }

        $parts = parse_url($uri);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower($parts['host'] ?? '');

        if ($host === '' || isset($parts['fragment']) || isset($parts['user'])) {
            return false;
        }

        return $scheme === 'https' || ($scheme === 'http' && \in_array($host, self::LOOPBACK_HOSTS, true));
    }
}

<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Detail;

/**
 * Field errors to show next to the inputs; "_" holds errors not tied to a field.
 */
final class ValidationFailed extends \RuntimeException
{
    /** @param array<string, string> $errors */
    public function __construct(public readonly array $errors)
    {
        parent::__construct('Some fields are not valid.');
    }
}

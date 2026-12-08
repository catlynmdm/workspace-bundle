<?php

declare(strict_types=1);

namespace Vezo\CatlynWorkspaceBundle\Security;

/** The rules a new password must follow; set under catlyn_workspace.password_policy. */
class PasswordPolicy
{
    /** @param array{min_length: int, uppercase: bool, lowercase: bool, digit: bool, symbol: bool} $passwordPolicy */
    public function __construct(private array $passwordPolicy)
    {
    }

    /** @return list<string> the rules the password breaks, as message keys */
    public function violations(string $password, ?string $username = null): array
    {
        $rules = $this->passwordPolicy;
        $broken = [];
        if (mb_strlen($password) < $rules['min_length']) {
            $broken[] = 'min_length';
        }
        if ($rules['uppercase'] && !preg_match('/\p{Lu}/u', $password)) {
            $broken[] = 'uppercase';
        }
        if ($rules['lowercase'] && !preg_match('/\p{Ll}/u', $password)) {
            $broken[] = 'lowercase';
        }
        if ($rules['digit'] && !preg_match('/\d/', $password)) {
            $broken[] = 'digit';
        }
        if ($rules['symbol'] && !preg_match('/[^\p{L}\d]/u', $password)) {
            $broken[] = 'symbol';
        }
        if ($username !== null && $username !== '' && mb_stripos($password, $username) !== false) {
            $broken[] = 'username';
        }

        return $broken;
    }

    /** For the UI, so it can show the rules before the user submits. */
    public function rules(): array
    {
        return $this->passwordPolicy;
    }
}

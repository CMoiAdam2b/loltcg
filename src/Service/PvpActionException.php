<?php

namespace App\Service;

/**
 * Refus métier d'une action PvP. Le code de l'exception est le statut HTTP à renvoyer.
 */
final class PvpActionException extends \RuntimeException
{
    public static function badRequest(string $message): self
    {
        return new self($message, 400);
    }

    public static function forbidden(string $message): self
    {
        return new self($message, 403);
    }

    public static function conflict(string $message): self
    {
        return new self($message, 409);
    }

    public function getHttpStatus(): int
    {
        $code = $this->getCode();

        return in_array($code, [400, 403, 404, 409], true) ? $code : 400;
    }
}

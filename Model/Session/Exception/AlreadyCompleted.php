<?php

namespace MaxMage\AgenticCommerce\Model\Session\Exception;

class AlreadyCompleted extends \RuntimeException
{
    public function __construct(private readonly array $sessionPayload)
    {
        parent::__construct('Session already completed.');
    }

    /** Return a spec-shaped session payload to send back */
    public function getSession(): array
    {
        return $this->sessionPayload;
    }
}

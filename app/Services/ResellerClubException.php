<?php

namespace App\Services;

/** A ResellerClub refusal or outage. $retryable: the request may not have reached RC (network) or RC had a server error. */
class ResellerClubException extends \RuntimeException
{
    public function __construct(string $message, int $code = 0, public bool $retryable = false)
    {
        parent::__construct($message, $code);
    }
}

<?php

namespace App\Services;

class BooksException extends \RuntimeException
{
    /** @param bool $transient network trouble or a Books server error: safe to try again later */
    public function __construct(string $message, int $code = 0, public bool $transient = false) { parent::__construct($message, $code); }
}

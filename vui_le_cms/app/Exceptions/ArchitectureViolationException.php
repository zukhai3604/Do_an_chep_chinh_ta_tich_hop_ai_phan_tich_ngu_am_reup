<?php

namespace App\Exceptions;

use Exception;

class ArchitectureViolationException extends Exception
{
    protected $code = 418;
}

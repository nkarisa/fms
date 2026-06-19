<?php

namespace App\Domain\Accounting\Exceptions;

use RuntimeException;

/**
 * Base for all journal-posting failures (unbalanced, closed period, invalid lines).
 */
class PostingException extends RuntimeException {}

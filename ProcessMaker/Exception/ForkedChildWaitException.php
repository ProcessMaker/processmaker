<?php

declare(strict_types=1);

namespace ProcessMaker\Exception;

use RuntimeException;

/**
 * Thrown when the parent cannot wait for a forked request or queue child.
 */
class ForkedChildWaitException extends RuntimeException
{
}

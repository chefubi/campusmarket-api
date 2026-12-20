<?php

namespace App\Support;

use RuntimeException;

// Thrown when an address given by a user is refused. The message is safe to show to the user.
class SsrfException extends RuntimeException
{
}

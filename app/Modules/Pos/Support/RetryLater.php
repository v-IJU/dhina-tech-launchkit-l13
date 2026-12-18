<?php

declare(strict_types=1);

namespace App\Modules\Pos\Support;

/** The record depends on one not received yet; the till keeps it and sends it again later. */
final class RetryLater extends \RuntimeException {}

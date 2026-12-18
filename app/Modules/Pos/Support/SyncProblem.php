<?php

declare(strict_types=1);

namespace App\Modules\Pos\Support;

/** The record cannot be stored; it goes to pos_sync_errors. */
final class SyncProblem extends \RuntimeException {}

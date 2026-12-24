<?php

declare(strict_types=1);

namespace App\Exceptions;

/** A rule refused the change. The message is written for staff and shown as it is. */
final class RecordRefusedException extends DomainException {}

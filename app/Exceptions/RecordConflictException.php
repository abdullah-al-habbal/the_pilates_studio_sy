<?php

declare(strict_types=1);

namespace App\Exceptions;

/** Another admin changed the record after this one opened it. */
final class RecordConflictException extends DomainException {}

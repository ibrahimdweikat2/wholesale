<?php

namespace App\Exceptions;

use RuntimeException;

/** A user-facing rule failure (shown as a validation error or toast, never a 500). */
final class BusinessRuleViolation extends RuntimeException {}

<?php

namespace App\Exceptions;

use DomainException;

/**
 * The requested family connection contradicts what is already recorded.
 * The message is written for the person using the system.
 */
class InvalidHouseholdLink extends DomainException {}

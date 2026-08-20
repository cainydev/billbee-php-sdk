<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Exception;

use LogicException;

/**
 * Programmer error — deliberately outside the BillbeeException runtime hierarchy.
 */
final class ConfigurationException extends LogicException
{
}

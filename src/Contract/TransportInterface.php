<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Contract;

use BillbeeDe\BillbeeAPI\Http\Request;
use Psr\Http\Message\ResponseInterface;

interface TransportInterface
{
    public function send(Request $request): ResponseInterface;
}

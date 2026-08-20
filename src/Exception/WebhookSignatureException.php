<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Exception;

/**
 * Thrown when an incoming webhook payload cannot be authenticated.
 *
 * This covers every failure mode of {@see \BillbeeDe\BillbeeAPI\Webhook\WebhookVerifier}:
 * a signature that does not match the payload, a signature that is empty or
 * structurally malformed, and a verifier configured with an empty secret.
 *
 * All of them mean the same thing to a consumer: the request is not proven to
 * come from Billbee and must be rejected (HTTP 401). The message never contains
 * the expected signature or the secret, so it is safe to log.
 */
final class WebhookSignatureException extends BillbeeException
{
}

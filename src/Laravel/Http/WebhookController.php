<?php

declare(strict_types=1);

namespace TlyPay\Bagisto\Laravel\Http;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use TlyPay\Bagisto\Sync\WebhookProcessor;

/**
 * `POST /tly-pay/webhook`: raw-body verification and processing, answered without a body except for a
 * connection check, whose exact JSON bytes are covered by its acknowledgment header.
 */
final class WebhookController extends Controller
{
    public function __invoke(Request $request, WebhookProcessor $processor): Response
    {
        $headers = [];
        foreach ($request->headers->all() as $name => $values) {
            $headers[strtolower((string) $name)] = is_array($values) ? (string) ($values[0] ?? '') : (string) $values;
        }
        $answer = $processor->handle($request->getContent(), $headers, time());
        return response($answer->body, $answer->status, $answer->headers);
    }
}

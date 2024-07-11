<?php

namespace App\Http\Middleware;


use Illuminate\Routing\Middleware\ThrottleRequests;
use Symfony\Component\HttpKernel\Exception\HttpException;

class DelayTransactionCallMiddleware extends ThrottleRequests
{
  protected function resolveRequestSignature($request): string
  {
    return "{$request->user()->id}_{$request->customer_reference}";
  }

  /**
   * Create a 'too many attempts' exception.
   *
   * @param  string  $key
   * @param  int  $maxAttempts
   * @return HttpException
   */
  protected function buildException($request, $key, $maxAttempts, $responseCallback = null): HttpException
  {
    $retryAfter = $this->getTimeUntilNextRetry($key);

    $headers = $this->getHeaders(
        $maxAttempts,
        $this->calculateRemainingAttempts($key, $maxAttempts, $retryAfter),
        $retryAfter
    );

    return new HttpException(
        429,
        'A transaction is already processing please wait for 1 minute before initiating another one.', null, $headers
    );
  }
}
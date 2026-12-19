<?php
declare(strict_types=1);

namespace App\Api\V1\Middleware;

use App\Api\V1\Http\Request;
use App\Api\V1\Http\Response;

/**
 * Middleware Interface
 * Every incoming request to an internal route must pass through an execution pipeline
 * before hitting the Controller.
 */
interface MiddlewareInterface
{
    /**
     * Process an incoming server request.
     *
     * @param Request $request
     * @param callable $next Returns Response
     * @return Response
     */
    public function handle(Request $request, callable $next): Response;
}

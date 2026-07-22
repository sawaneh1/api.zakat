<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Base class for business-rule violations surfaced by the service layer.
 * Renders as a consistent JSON error so controllers never format errors.
 */
class DomainException extends RuntimeException
{
    protected int $status = 422;

    public function status(): int
    {
        return $this->status;
    }

    public function render(Request $request): ?JsonResponse
    {
        if (! $request->expectsJson() && ! $request->is('api/*')) {
            return null;
        }

        return response()->json([
            'message' => $this->getMessage(),
            'error' => class_basename(static::class),
        ], $this->status);
    }
}

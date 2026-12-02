<?php

namespace App\Http\Middleware;

use App\Models\SecurityActivityEvent;
use Closure;
use Illuminate\Http\Request;
use Throwable;
use Symfony\Component\HttpFoundation\Response;

class AuditMutatingRequest
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->shouldAudit($request)) {
            return $next($request);
        }

        try {
            $response = $next($request);
        } catch (Throwable $exception) {
            $this->recordSafely($request, 500, 'server_error');

            throw $exception;
        }

        $result = $this->result($request, $response);
        $this->recordSafely($request, $response->getStatusCode(), $result);

        return $response;
    }

    private function shouldAudit(Request $request): bool
    {
        if (in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return true;
        }

        $route = $request->route();
        $routeName = is_object($route) ? (string) $route->getName() : '';

        return str_contains($routeName, 'export')
            || str_ends_with($routeName, '.csv')
            || str_ends_with($routeName, '.pdf')
            || str_contains($routeName, 'download')
            || str_contains($routeName, 'voucher');
    }

    private function result(Request $request, Response $response): string
    {
        if ($response->getStatusCode() === 403) {
            return 'forbidden';
        }

        if ($response->getStatusCode() === 422 || ($request->hasSession() && $request->session()->has('errors'))) {
            return 'validation_failed';
        }

        return $response->isSuccessful() || $response->isRedirection()
            ? 'success'
            : 'failed';
    }

    private function recordSafely(Request $request, int $status, string $result): void
    {
        try {
            $this->record($request, $status, $result);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    private function record(Request $request, int $status, string $result): void
    {
        $actor = $request->user();
        if ($actor === null) {
            return;
        }

        $route = $request->route();
        $routeName = is_object($route) ? ($route->getName() ?: 'unnamed') : 'unnamed';
        $action = $result === 'success' ? 'system_action_succeeded' : 'system_action_failed';

        SecurityActivityEvent::query()->create([
            'actor_id' => $actor->id,
            'action' => $action,
            'summary' => "{$actor->name} performed {$request->method()} {$routeName} ({$result}).",
            'metadata' => [
                'route' => $routeName,
                'method' => $request->method(),
                'uri' => $request->path(),
                'status' => $status,
                'result' => $result,
            ],
            'ip_address' => $request->ip(),
            'occurred_at' => now(),
        ]);
    }
}

<?php

namespace App\Core;

/**
 * Handles one web request end to end: route it, then turn any error into the
 * right response (JSON for /api/*, an HTML error page for everything else).
 */
final class App
{
    public static function handle(): void
    {
        $request = Request::capture();

        try {
            if ($request->isApi() && $request->method === 'OPTIONS') {
                $response = Response::noContent();
            } else {
                $router = new Router();
                (require BASE_PATH . '/src/routes.php')($router);
                $response = $router->dispatch($request);
            }
        } catch (\Throwable $e) {
            $response = self::renderError($request, $e);
        }

        if ($request->isApi()) {
            // Same-origin pages don't need this; it keeps the API usable from
            // other origins (e.g. a mobile app or a separate frontend).
            $response = $response->withHeaders([
                'Access-Control-Allow-Origin' => '*',
                'Access-Control-Allow-Methods' => 'GET, POST, PUT, PATCH, DELETE, OPTIONS',
                'Access-Control-Allow-Headers' => 'Authorization, Content-Type, Accept',
            ]);
        }

        $response->send();
    }

    private static function renderError(Request $request, \Throwable $e): Response
    {
        if ($e instanceof \PDOException && str_starts_with((string) $e->getCode(), '23')) {
            // Integrity constraint (duplicate unique key, missing foreign key, ...):
            // the request conflicts with existing data, so report it rather than crash.
            $e = new HttpException(422, 'This conflicts with an existing record (it may be a duplicate).');
        }

        if ($e instanceof HttpException) {
            if ($request->isApi()) {
                return Response::json(['message' => $e->getMessage()] + $e->extra, $e->status);
            }

            return $e->status === 404
                ? Response::view('errors/404', [], 404)
                : Response::view('errors/500', [], $e->status);
        }

        error_log((string) $e);

        if ($request->isApi()) {
            $body = ['message' => 'Server Error'];
            if (config('app.debug')) {
                $body = [
                    'message' => $e->getMessage(),
                    'exception' => get_class($e),
                    'file' => $e->getFile(),
                    'line' => $e->getLine(),
                ];
            }

            return Response::json($body, 500);
        }

        return Response::view('errors/500', ['error' => config('app.debug') ? $e : null], 500);
    }
}

<?php

namespace App\Core;

/**
 * Maps METHOD + path to a [ControllerClass, 'method'] handler. Path segments
 * written as {name} match digits only and are passed to the handler as ints,
 * after the Request. Routes are tried in the order they were added.
 */
final class Router
{
    private array $routes = [];

    /**
     * @param callable[] $middleware run in order before the handler; each takes
     *                               the Request and throws to stop the request
     */
    public function add(string $method, string $path, array|\Closure $handler, array $middleware = []): void
    {
        $regex = '#^' . preg_replace('#\\\\\{\w+\\\\\}#', '(\d+)', preg_quote($path, '#')) . '$#';

        $this->routes[] = compact('method', 'regex', 'handler', 'middleware');
    }

    public function get(string $path, array|\Closure $handler, array $middleware = []): void
    {
        $this->add('GET', $path, $handler, $middleware);
    }

    public function post(string $path, array|\Closure $handler, array $middleware = []): void
    {
        $this->add('POST', $path, $handler, $middleware);
    }

    /** PUT, with PATCH accepted as an alias. */
    public function put(string $path, array|\Closure $handler, array $middleware = []): void
    {
        $this->add('PUT', $path, $handler, $middleware);
        $this->add('PATCH', $path, $handler, $middleware);
    }

    public function delete(string $path, array|\Closure $handler, array $middleware = []): void
    {
        $this->add('DELETE', $path, $handler, $middleware);
    }

    public function dispatch(Request $request): Response
    {
        $pathMatched = false;

        foreach ($this->routes as $route) {
            if (! preg_match($route['regex'], $request->path, $matches)) {
                continue;
            }
            $pathMatched = true;

            if ($route['method'] !== $request->method) {
                continue;
            }

            foreach ($route['middleware'] as $middleware) {
                $middleware($request);
            }

            $handler = $route['handler'];
            if (is_array($handler)) {
                [$class, $method] = $handler;
                $handler = [new $class(), $method];
            }

            $result = $handler($request, ...array_map('intval', array_slice($matches, 1)));

            return $result instanceof Response ? $result : Response::json($result);
        }

        if ($pathMatched) {
            throw new HttpException(405, "The {$request->method} method is not supported for this route.");
        }

        throw new HttpException(404, $request->isApi() ? "The route {$request->path} could not be found." : 'Not found.');
    }
}

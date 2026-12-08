<?php

declare(strict_types=1);

namespace App;

final class Router
{
    /** @var list<array{method: string, path: string, regex: string, controller: AbstractController}> */
    private array $routes = [];

    public function add(string $method, string $path, AbstractController $controller): self
    {
        if (!str_starts_with($path, '/')) {
            throw new \InvalidArgumentException('Route paths must start with /.');
        }

        $method = strtoupper($method);
        $regex = $this->compilePath($path);
        foreach ($this->routes as $route) {
            if ($route['method'] === $method && $route['path'] === $path) {
                throw new \InvalidArgumentException(sprintf('Duplicate route: %s %s', $method, $path));
            }
        }

        $this->routes[] = [
            'method' => $method,
            'path' => $path,
            'regex' => $regex,
            'controller' => $controller,
        ];

        return $this;
    }

    public function dispatch(Request $request): Response
    {
        $allowedMethods = [];
        $metricRoute = null;

        foreach ($this->routes as $route) {
            if (preg_match($route['regex'], $request->path, $matches) !== 1) {
                continue;
            }

            $allowedMethods[] = $route['method'];
            $metricRoute ??= $this->metricPath($route['path']);
            if ($route['method'] !== $request->method) {
                continue;
            }

            // Use a bounded, parameter-free route label for Prometheus.
            $_SERVER['APP_METRIC_ROUTE'] = $this->metricPath($route['path']);
            $params = [];
            foreach ($matches as $name => $value) {
                if (is_string($name)) {
                    $params[$name] = $value;
                }
            }

            return ($route['controller'])($request->withRouteParams($params));
        }

        if ($metricRoute !== null) {
            $_SERVER['APP_METRIC_ROUTE'] = $metricRoute;
            $allow = implode(', ', array_values(array_unique($allowedMethods)));
            if ($request->path === '/api' || str_starts_with($request->path, '/api/')) {
                return Response::json([
                    'error' => [
                        'code' => 'METHOD_NOT_ALLOWED',
                        'message' => 'Этот метод не поддерживается.',
                    ],
                ], 405, ['Allow' => $allow]);
            }
            return new Response('Method Not Allowed', 405, [
                'Content-Type' => 'text/plain; charset=utf-8',
                'Allow' => $allow,
            ]);
        }

        $_SERVER['APP_METRIC_ROUTE'] = 'other';
        if ($request->path === '/api' || str_starts_with($request->path, '/api/')) {
            return Response::json([
                'error' => [
                    'code' => 'NOT_FOUND',
                    'message' => 'API route not found.',
                ],
            ], 404);
        }

        return new Response('Not Found', 404, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    private function compilePath(string $path): string
    {
        if ($path === '/') {
            return '#^/$#D';
        }

        $segments = explode('/', trim($path, '/'));
        $compiled = [];
        $parameterNames = [];
        foreach ($segments as $segment) {
            if (preg_match('/^\{([A-Za-z][A-Za-z0-9_]*)\}$/', $segment, $matches) === 1) {
                $name = $matches[1];
                if (isset($parameterNames[$name])) {
                    throw new \InvalidArgumentException('Route parameter names must be unique.');
                }
                $parameterNames[$name] = true;
                $compiled[] = '(?P<' . $name . '>[1-9][0-9]*)';
                continue;
            }

            if (str_contains($segment, '{') || str_contains($segment, '}')) {
                throw new \InvalidArgumentException(sprintf('Invalid route segment: %s', $segment));
            }
            $compiled[] = preg_quote($segment, '#');
        }

        return '#^/' . implode('/', $compiled) . '$#D';
    }

    private function metricPath(string $path): string
    {
        return (string) preg_replace('/\{[A-Za-z][A-Za-z0-9_]*\}/', ':id', $path);
    }
}

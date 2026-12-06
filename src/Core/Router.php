<?php
declare(strict_types=1);

namespace App\Core;

final class Router
{
    private array $routes = [];

    /** $module: null = any logged-in user, 'public' = no login, else module name for permission check */
    public function add(string $method, string $pattern, array $handler, ?string $module = null): void
    {
        $regex = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>[^/]+)', $pattern) . '$#';
        $this->routes[] = [$method, $regex, $handler, $module];
    }

    public function get(string $p, array $h, ?string $m = null): void
    {
        $this->add('GET', $p, $h, $m);
    }

    public function post(string $p, array $h, ?string $m = null): void
    {
        $this->add('POST', $p, $h, $m);
    }

    public function dispatch(Request $req): void
    {
        foreach ($this->routes as [$method, $regex, $handler, $module]) {
            if ($method !== $req->method || !preg_match($regex, $req->path, $m)) {
                continue;
            }
            $params = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);

            if ($module !== 'public' && $module !== 'webhook') {
                if (!Auth::user()) {
                    if ($req->method === 'GET') {
                        redirect('/login');
                    }
                    http_response_code(401);
                    echo 'Login required.';
                    return;
                }
                if ($module !== null && !Auth::can($module, $req->method !== 'GET')) {
                    $this->deny();
                    return;
                }
            }
            if ($req->method === 'POST' && $module !== 'webhook') {
                session_boot();
                $sent = (string) ($req->body['_csrf'] ?? '');
                if (!hash_equals($_SESSION['csrf'] ?? '', $sent)) {
                    http_response_code(419);
                    echo 'Your session expired or the CSRF token is invalid. Refresh the page and try again.';
                    return;
                }
            }
            [$class, $fn] = $handler;
            $out = (new $class())->$fn($req, $params);
            if (is_string($out)) {
                echo $out;
            }
            return;
        }
        http_response_code(404);
        echo View::render('layout/error', ['code' => 404, 'message' => 'Page not found.'], '');
    }

    private function deny(): void
    {
        http_response_code(403);
        echo View::render('layout/error', ['code' => 403, 'message' => 'Your role does not have permission for this action.'], '');
    }
}

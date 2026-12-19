<?php

declare(strict_types=1);

namespace Dgtlss\Atlas\Preview;

use Dgtlss\Atlas\AtlasManager;
use Dgtlss\Atlas\Http\Middleware\TransformAtlasResponse;
use Dgtlss\Atlas\Http\Negotiator;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Routing\Middleware\ValidateSignature;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use InvalidArgumentException;

final class Routes
{
    public function __construct(private Router $router, private AtlasManager $atlas, private Negotiator $negotiator) {}

    public function optedIn(Route $route): bool
    {
        return (bool) array_intersect(['atlas', TransformAtlasResponse::class], $route->middleware());
    }

    public function all(): iterable
    {
        foreach ($this->router->getRoutes() as $route) {
            if ($this->optedIn($route)) {
                yield $route;
            }
        }
    }

    public function get(string $name): Route
    {
        $route = $this->router->getRoutes()->getByName($name);
        if (! $this->atlas->enabled() || ! $route || ! $this->optedIn($route) || ! in_array('GET', $route->methods(), true)) {
            throw new InvalidArgumentException("Unavailable Atlas GET route: $name");
        }
        foreach ([...$route->middleware(), ...$this->router->gatherRouteMiddleware($route)] as $middleware) {
            if (! is_string($middleware)) {
                continue;
            }
            $type = explode(':', $middleware)[0];
            if (in_array(strtolower($type), ['signed', 'auth', 'auth.basic', 'auth.session'], true)
                || is_a($type, ValidateSignature::class, true)
                || is_a($type, Authenticate::class, true)) {
                throw new InvalidArgumentException("Protected or signed route: $name");
            }
        }

        return $route;
    }

    public function listings(): array
    {
        $rows = [];
        foreach ($this->all() as $route) {
            $o = $this->atlas->optionsFor($route);
            $rows[] = ['name' => $route->getName() ?? '', 'uri' => $route->uri(), 'methods' => implode('|', $route->methods()), 'formats' => implode(',', $o['formats']),
                'query' => $this->negotiator->parameter($o) ?? 'off', 'discovery' => is_array($o['discovery']) && ($o['discovery']['published'] ?? true) ? 'approved' : 'off'];
        }

        return $rows;
    }
}

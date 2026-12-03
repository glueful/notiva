<?php

declare(strict_types=1);

namespace Glueful\Extensions\Notiva\Tests\Unit;

use Glueful\Bootstrap\ApplicationContext;
use Glueful\Extensions\Notiva\NotivaServiceProvider;
use Glueful\Routing\Router;
use Glueful\Routing\RouteSwitches;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * The extension's HTTP routes sit behind the `notiva.routes.enabled` framework route switch, not an
 * `if (config(...))` around loadRoutesFrom(): the value is part of the cached route table's
 * signature, so turning it off in `.env` removes the routes instead of leaving them live under
 * the route cache.
 */
final class NotivaRouteSwitchTest extends TestCase
{
    private const SWITCH = 'notiva.routes.enabled';

    public function testRoutesAreRegisteredByDefault(): void
    {
        [$routes, $context] = $this->load([]);

        self::assertContains('POST /notiva/devices', $routes);
        foreach ($routes as $route) {
            self::assertStringContainsString(' /notiva', $route);
        }
        self::assertSame(
            '1',
            $context->routeSignatureInputs()[RouteSwitches::SIGNATURE_PREFIX . self::SWITCH] ?? null
        );
    }

    public function testSwitchingOffRegistersNoRoutes(): void
    {
        [$routes, $context] = $this->load([self::SWITCH => false]);

        self::assertSame([], $routes);
        self::assertSame(
            '0',
            $context->routeSignatureInputs()[RouteSwitches::SIGNATURE_PREFIX . self::SWITCH] ?? null
        );
    }

    public function testEnvStyleStringValueSwitchesOff(): void
    {
        [$routes] = $this->load([self::SWITCH => 'false']);

        self::assertSame([], $routes);
    }

    public function testTheProviderDeclaresTheSwitchWithTheConfigDefault(): void
    {
        $config = require dirname(__DIR__, 2) . '/config/notiva.php';

        self::assertSame(
            [self::SWITCH => (bool) $config['routes']['enabled']],
            NotivaServiceProvider::ROUTE_SWITCHES
        );
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array{0: list<string>, 1: ApplicationContext} sorted "METHOD /path" routes
     */
    private function load(array $overrides): array
    {
        $context = new ApplicationContext(basePath: sys_get_temp_dir(), environment: 'testing');
        foreach ($overrides as $key => $value) {
            $context->overrideConfig($key, $value);
        }
        $switches = RouteSwitches::forContext($context);
        foreach (NotivaServiceProvider::ROUTE_SWITCHES as $key => $default) {
            $switches->declare($key, $default);
        }
        // Only the route switches: no ApplicationContext binding keeps the route cache off.
        $container = new class ($switches) implements ContainerInterface {
            public function __construct(private RouteSwitches $switches)
            {
            }

            public function get(string $id): mixed
            {
                if ($id === RouteSwitches::class) {
                    return $this->switches;
                }

                throw new \RuntimeException("Unknown service: {$id}");
            }

            public function has(string $id): bool
            {
                return $id === RouteSwitches::class;
            }
        };

        $router = new Router($container);
        (static function (Router $router, string $path): void {
            require $path;
        })($router, dirname(__DIR__, 2) . '/routes.php');

        $routes = array_map(
            static fn (array $route): string => $route['method'] . ' ' . $route['path'],
            $router->getAllRoutes()
        );
        sort($routes);

        return [$routes, $context];
    }
}

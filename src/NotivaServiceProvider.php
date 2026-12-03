<?php

declare(strict_types=1);

namespace Glueful\Extensions\Notiva;

use Glueful\Bootstrap\ApplicationContext;
use Glueful\Extensions\Notiva\Controllers\DeviceController;
use Glueful\Extensions\Notiva\Services\DeviceRegistry;
use Glueful\Extensions\ServiceProvider;

class NotivaServiceProvider extends ServiceProvider
{
    /**
     * The route switch routes.php gates on: `config key => default`, matching config/notiva.php.
     * A switch (not `if (config(...))` around loadRoutesFrom()) puts the value in the cached route
     * table's signature, so flipping it in config or `.env` rebuilds the table instead of serving
     * stale routes.
     *
     * @var array<string, bool>
     */
    public const ROUTE_SWITCHES = [
        'notiva.routes.enabled' => true,
    ];

    private static ?string $cachedVersion = null;

    /**
     * Read the extension version from composer.json (cached)
     */
    public static function composerVersion(): string
    {
        if (self::$cachedVersion === null) {
            $path = __DIR__ . '/../composer.json';
            $composer = json_decode(file_get_contents($path), true);
            // Canonical version lives under extra.glueful.version (this is a library package
            // with no top-level "version" key); fall back to a top-level key then a sentinel.
            self::$cachedVersion = $composer['extra']['glueful']['version']
                ?? ($composer['version'] ?? '0.0.0');
        }

        return self::$cachedVersion;
    }

    public function getName(): string
    {
        return 'Notiva';
    }

    public function getVersion(): string
    {
        return self::composerVersion();
    }

    public function getDescription(): string
    {
        return 'Push notifications for Glueful (FCM, APNs, Web Push)';
    }

    public static function services(): array
    {
        return [
            PushFormatter::class => [
                'class' => PushFormatter::class,
                'shared' => true,
            ],
            PushChannel::class => [
                'class' => PushChannel::class,
                'shared' => true,
                'autowire' => true,
            ],
            NotivaProvider::class => [
                'class' => NotivaProvider::class,
                'shared' => true,
                'autowire' => true,
            ],
            DeviceRegistry::class => [
                'class' => DeviceRegistry::class,
                'shared' => true,
                'autowire' => true,
            ],
            DeviceController::class => [
                'class' => DeviceController::class,
                'shared' => true,
                'autowire' => true,
            ],
        ];
    }

    public function register(ApplicationContext $context): void
    {
        $this->mergeConfig('notiva', require __DIR__ . '/../config/notiva.php');
        foreach (self::ROUTE_SWITCHES as $key => $default) {
            $this->declareRouteSwitch($key, $default);
        }
    }

    public function boot(ApplicationContext $context): void
    {
        // Register the push channel and its before/after-send hooks through the framework's
        // extension helpers (1.51.0+). These resolve the shared container ChannelManager /
        // NotificationDispatcher and no-op if the notification subsystem isn't present — this is
        // now the only wiring path (the framework no longer hardcodes notification providers).
        $this->registerNotificationChannel($this->app->get(PushChannel::class));
        $this->registerNotificationExtension($this->app->get(NotivaProvider::class));

        // routes.php gates itself on the `notiva.routes.enabled` route switch.
        $this->loadRoutesFrom(__DIR__ . '/../routes.php');

        // Register extension metadata for CLI and diagnostics
        try {
            $this->app->get(\Glueful\Extensions\ExtensionManager::class)->registerMeta(self::class, [
                'slug' => 'notiva',
                'name' => 'Notiva',
                'version' => self::composerVersion(),
                'description' => 'Push notifications for Glueful (FCM, APNs, Web Push)',
            ]);
        } catch (\Throwable $e) {
            error_log('[Notiva] Failed to register extension metadata: ' . $e->getMessage());
        }
    }
}

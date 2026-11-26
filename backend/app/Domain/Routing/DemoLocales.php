<?php

declare(strict_types=1);

namespace App\Domain\Routing;

/**
 * The app locales a demo fan can switch to, to try regional routing without changing the device.
 */
final class DemoLocales
{
    /**
     * @return array<string, string> locale code => name
     */
    public static function all(): array
    {
        $locales = config('routing.demo_locales');

        return is_array($locales) ? array_filter($locales, is_string(...)) : [];
    }
}

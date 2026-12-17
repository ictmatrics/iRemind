<?php

declare(strict_types=1);

namespace IRemind\Config;

final class Env
{
    private static bool $loaded = false;
    /** @var array<string, string> */
    private static array $values = [];

    public static function load(string $envPath): void
    {
        if (self::$loaded) {
            return;
        }

        if (is_file($envPath)) {
            $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if ($lines !== false) {
                foreach ($lines as $line) {
                    $trimmed = trim($line);
                    if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                        continue;
                    }
                    $eqPos = strpos($trimmed, '=');
                    if ($eqPos === false) {
                        continue;
                    }
                    $key = trim(substr($trimmed, 0, $eqPos));
                    $val = trim(substr($trimmed, $eqPos + 1));
                    if (
                        (str_starts_with($val, '"') && str_ends_with($val, '"'))
                        || (str_starts_with($val, "'") && str_ends_with($val, "'"))
                    ) {
                        $val = substr($val, 1, -1);
                    }
                    self::$values[$key] = $val;
                    if (getenv($key) === false) {
                        putenv($key . '=' . $val);
                    }
                }
            }
        }

        self::$loaded = true;
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        $envVal = getenv($key);
        if ($envVal !== false) {
            return $envVal;
        }

        return self::$values[$key] ?? $default;
    }
}

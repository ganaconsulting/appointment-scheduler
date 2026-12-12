<?php
/*
 * For projects that don't use Composer: require this file once and every
 * Gana\Scheduler class loads from src/ when first used.
 */
spl_autoload_register(static function (string $class): void {
    $prefix = 'Gana\\Scheduler\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $file = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

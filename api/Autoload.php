<?php
declare(strict_types=1);
// Autocargador PSR-4 para el espacio IE22627\ (directorio api/). Sin dependencias externas.
spl_autoload_register(function (string $class): void {
    $prefix = 'IE22627\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

<?php
declare(strict_types=1);
$Root = dirname(__DIR__);
if (is_file($Root . '/vendor/autoload.php')) { require_once $Root . '/vendor/autoload.php'; }
spl_autoload_register(static function (string $Class) use ($Root): void {
    $Prefix = 'GalacticShrine\\Odyssey\\';
    if (!str_starts_with($Class, $Prefix)) { return; }
    $File = $Root . '/src/' . str_replace('\\', '/', substr($Class, strlen($Prefix))) . '.php';
    if (is_file($File)) { require $File; }
});

<?php

/**
 * Arranque de las pruebas: crea la base de datos de pruebas si no existe.
 *
 * Las pruebas usan RefreshDatabase (borran y recrean las tablas), así que NUNCA deben correr contra
 * la base de datos real. phpunit.xml fuerza DB_DATABASE=chocolateria_test; aquí se crea con las mismas
 * credenciales del .env (host, puerto, usuario y contraseña).
 */
require __DIR__ . '/../vendor/autoload.php';

$env = Dotenv\Dotenv::createArrayBacked(__DIR__ . '/..')->safeLoad();

$base = $_ENV['DB_DATABASE'] ?? getenv('DB_DATABASE') ?: 'chocolateria_test';
if (! str_ends_with($base, '_test')) {
    fwrite(STDERR, "Por seguridad, la base de datos de pruebas debe terminar en _test (actual: {$base}).\n");
    exit(1);
}

$host = $env['DB_HOST'] ?? '127.0.0.1';
$puerto = $env['DB_PORT'] ?? '3306';

try {
    $pdo = new PDO("mysql:host={$host};port={$puerto}", $env['DB_USERNAME'] ?? 'root', $env['DB_PASSWORD'] ?? '');
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$base}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
} catch (PDOException $e) {
    fwrite(STDERR, "No se pudo crear la base de datos de pruebas: {$e->getMessage()}\n");
    exit(1);
}

<?php

function esConexionHttps(): bool
{
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        return true;
    }

    $protocoloProxy = strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
    return $protocoloProxy === 'https';
}

function obtenerRutaBaseApp(): string
{
    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $marcadores = ['/api/', '/models/', '/public/'];

    foreach ($marcadores as $marcador) {
        $pos = strpos($script, $marcador);
        if ($pos !== false) {
            return rtrim(substr($script, 0, $pos), '/');
        }
    }

    return rtrim(str_replace('/index.php', '', $script), '/');
}

function obtenerUrlBaseApp(): string
{
    $proto = esConexionHttps() ? 'https' : 'http';
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    return $proto . '://' . $host . obtenerRutaBaseApp();
}

function obtenerUrlPublica(string $path = ''): string
{
    $carpetaPublica = trim((string) (getenv('APP_PUBLIC_PATH') ?: 'public'), '/');
    $path = ltrim($path, '/');
    $partes = array_filter([$carpetaPublica, $path], static fn($parte) => $parte !== '');

    return obtenerUrlBaseApp() . '/' . implode('/', $partes);
}


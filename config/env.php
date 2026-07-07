<?php

function cargarVariablesEntorno(string $rutaProyecto): void
{
    static $cargado = false;
    if ($cargado) {
        return;
    }

    $cargado = true;
    $archivoEnv = rtrim($rutaProyecto, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . '.env';
    if (!is_file($archivoEnv) || !is_readable($archivoEnv)) {
        return;
    }

    $lineas = file($archivoEnv, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (!is_array($lineas)) {
        return;
    }

    foreach ($lineas as $linea) {
        $linea = trim($linea);
        if ($linea === '' || substr($linea, 0, 1) === '#') {
            continue;
        }

        $pos = strpos($linea, '=');
        if ($pos === false) {
            continue;
        }

        $clave = trim(substr($linea, 0, $pos));
        $valor = trim(substr($linea, $pos + 1));
        if ($clave === '') {
            continue;
        }

        if (
            (strlen($valor) >= 2) &&
            (($valor[0] === '"' && substr($valor, -1) === '"') || ($valor[0] === "'" && substr($valor, -1) === "'"))
        ) {
            $valor = substr($valor, 1, -1);
        }

        if (getenv($clave) === false) {
            putenv($clave . '=' . $valor);
            $_ENV[$clave] = $valor;
            $_SERVER[$clave] = $valor;
        }
    }
}

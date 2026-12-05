<?php
declare(strict_types=1);
namespace IE22627\Application\Ports;

interface AuditoriaPort
{
    public function registrar(string $accion, string $detalle, ?string $usuarioId = null): void;
}

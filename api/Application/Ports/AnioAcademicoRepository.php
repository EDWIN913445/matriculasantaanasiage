<?php
declare(strict_types=1);
namespace IE22627\Application\Ports;

interface AnioAcademicoRepository
{
    public function bloquear(string $id): ?array;
    public function buscar(string $id): ?array;
    // Fase 5: fecha de inicio de clases (null = inicio del año escolar).
    public function guardarInicioDeClases(string $id, ?string $fecha): void;
}

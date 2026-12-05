<?php
declare(strict_types=1);
namespace IE22627\Application\Ports;

// Puerto de cuentas de estudiante (Fase 4): una cuenta por estudiante, creada por Administración.
interface CuentaEstudianteRepository
{
    public function estudianteDeUsuario(string $usuarioId): ?string;
    // Matrícula más reciente del estudiante (activa primero) con año, grado y sección.
    public function matriculaVigente(string $estudianteId): ?array;
    // Resumen de la matrícula con nombres de estudiante, grado, sección y año (modelo de lectura).
    public function resumenMatricula(string $matriculaId): ?array;
}
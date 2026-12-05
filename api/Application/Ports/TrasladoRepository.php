<?php
declare(strict_types=1);
namespace IE22627\Application\Ports;

interface TrasladoRepository
{
    public function institucionExiste(string $id): bool;
    public function insertar(array $traslado, array $documentos): string;
}

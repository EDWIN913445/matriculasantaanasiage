<?php
declare(strict_types=1);
namespace IE22627\Application\Ports;

interface FaseRepository
{
    public function bloquear(string $id): ?array;
}

<?php
declare(strict_types=1);
// Explicit CLI-only fixture, never deploy with the public API.
if(PHP_SAPI!=='cli'||getenv('IE22627_ENV')!=='test'||!preg_match('/^ie22627_(test|ui)_/',getenv('IE22627_DB_NAME')?:''))throw new RuntimeException('Fixture fuera de una base aislada.');
function seedData(): array
{
    return [
        'institutions' => [
            ['id' => 'ie-1', 'code' => 'POR-CONFIRMAR', 'name' => 'I.E. Santa Ana, Chincha Alta', 'level' => 'Secundaria', 'management' => 'Pública de gestión directa', 'address' => 'Por confirmar', 'district' => 'Chincha Alta', 'phone' => 'Por confirmar', 'email' => 'contacto@santaana.example'],
            ['id' => 'ie-2', 'code' => 'POR-CONFIRMAR-2', 'name' => 'I.E. Santa Ana, Chincha Alta — sede de prueba', 'level' => 'Secundaria', 'management' => 'Pública de gestión directa', 'address' => 'Por confirmar', 'district' => 'Chincha Alta', 'phone' => 'Por confirmar', 'email' => 'jardines@santaana.example'],
        ],
        'schoolYears' => [
            ['id' => 'y-2026', 'year' => 2026, 'start' => '2026-03-09', 'end' => '2026-12-18', 'payrollClose' => '2026-04-30', 'evaluationType' => 'Por competencias', 'people' => 324, 'workDays' => 184, 'shift' => 'Mañana', 'pedagogicalHours' => 30, 'status' => 'Activo'],
            ['id' => 'y-2025', 'year' => 2025, 'start' => '2025-03-10', 'end' => '2025-12-19', 'payrollClose' => '2025-04-30', 'evaluationType' => 'Por competencias', 'people' => 308, 'workDays' => 183, 'shift' => 'Mañana', 'pedagogicalHours' => 30, 'status' => 'Cerrado'],
        ],
        'phases' => [
            ['id' => 'ph-1', 'code' => 'REG', 'description' => 'Fase regular', 'from' => '2026-03-09', 'to' => '2026-12-18', 'attendance' => true, 'status' => 'Activo'],
            ['id' => 'ph-2', 'code' => 'REC', 'description' => 'Fase de recuperación', 'from' => '2027-01-11', 'to' => '2027-02-12', 'attendance' => false, 'status' => 'Inactivo'],
        ],
        'periods' => [
            ['id' => 'p-1', 'description' => 'Primer bimestre', 'start' => '2026-03-09', 'end' => '2026-05-15'],
            ['id' => 'p-2', 'description' => 'Segundo bimestre', 'start' => '2026-05-18', 'end' => '2026-07-24'],
            ['id' => 'p-3', 'description' => 'Tercer bimestre', 'start' => '2026-08-10', 'end' => '2026-10-09'],
            ['id' => 'p-4', 'description' => 'Cuarto bimestre', 'start' => '2026-10-12', 'end' => '2026-12-18'],
        ],
        'grades' => [
            ['id' => 'g-1', 'level' => 'Secundaria', 'name' => '1.º grado', 'sections' => [
                ['id' => 's-1a', 'level' => 'Secundaria', 'grade' => '1.º grado', 'name' => 'A', 'classroom' => 'Aula 101', 'shift' => 'Mañana', 'phase' => 'Regular', 'capacity' => 28, 'leader' => 'Rosa Medina Campos', 'courses' => [
                    ['id' => 'c-1', 'code'=>'TEST-c-1', 'name' => 'Comunicación', 'hours' => 6], ['id' => 'c-2', 'code'=>'TEST-c-2', 'name' => 'Matemática', 'hours' => 6], ['id' => 'c-3', 'code'=>'TEST-c-3', 'name' => 'Ciencias Sociales', 'hours' => 3],
                ]],
                ['id' => 's-1b', 'level' => 'Secundaria', 'grade' => '1.º grado', 'name' => 'B', 'classroom' => 'Aula 102', 'shift' => 'Mañana', 'phase' => 'Regular', 'capacity' => 27, 'leader' => 'Mario Quispe León', 'courses' => [
                    ['id' => 'c-4', 'code'=>'TEST-c-4', 'name' => 'Comunicación', 'hours' => 6], ['id' => 'c-5', 'code'=>'TEST-c-5', 'name' => 'Matemática', 'hours' => 6],
                ]],
            ]],
            ['id' => 'g-2', 'level' => 'Secundaria', 'name' => '2.º grado', 'sections' => [
                ['id' => 's-2a', 'level' => 'Secundaria', 'grade' => '2.º grado', 'name' => 'A', 'classroom' => 'Aula 201', 'shift' => 'Mañana', 'phase' => 'Regular', 'capacity' => 30, 'leader' => 'Elena Paredes Soto', 'courses' => [
                    ['id' => 'c-6', 'code'=>'TEST-c-6', 'name' => 'Comunicación', 'hours' => 6], ['id' => 'c-7', 'code'=>'TEST-c-7', 'name' => 'Ciencia y Tecnología', 'hours' => 4],
                ]],
            ]],
            ['id' => 'g-3', 'level' => 'Secundaria', 'name' => '3.º grado', 'sections' => [
                ['id' => 's-3a', 'level' => 'Secundaria', 'grade' => '3.º grado', 'name' => 'A', 'classroom' => 'Aula 301', 'shift' => 'Mañana', 'phase' => 'Regular', 'capacity' => 29, 'leader' => 'Carlos Salazar Ríos', 'courses' => []],
            ]],
            ['id' => 'g-4', 'level' => 'Secundaria', 'name' => '4.º grado', 'sections' => [
                ['id' => 's-4a', 'level' => 'Secundaria', 'grade' => '4.º grado', 'name' => 'A', 'classroom' => 'Aula 401', 'shift' => 'Mañana', 'phase' => 'Regular', 'capacity' => 30, 'leader' => 'Lucía Torres Ramos', 'courses' => []],
            ]],
        ],
        'vacancies' => [
            ['id' => 'v-1', 'grade' => '1.º grado', 'regular' => 50, 'special' => 5],
            ['id' => 'v-2', 'grade' => '2.º grado', 'regular' => 27, 'special' => 3],
            ['id' => 'v-3', 'grade' => '3.º grado', 'regular' => 26, 'special' => 3],
            ['id' => 'v-4', 'grade' => '4.º grado', 'regular' => 27, 'special' => 3],
        ],
        'staff' => [
            ['id' => 'st-1', 'documentType' => 'DNI', 'document' => '70481236', 'firstName' => 'Rosa', 'lastName' => 'Medina Campos', 'email' => 'rosa.medina@demo.test', 'phone' => '900 111 222', 'role' => 'Docente', 'status' => 'Activo'],
            ['id' => 'st-2', 'documentType' => 'DNI', 'document' => '71845029', 'firstName' => 'Mario', 'lastName' => 'Quispe León', 'email' => 'mario.quispe@demo.test', 'phone' => '900 222 333', 'role' => 'Docente', 'status' => 'Activo'],
            ['id' => 'st-3', 'documentType' => 'CE', 'document' => 'CE503841', 'firstName' => 'Elena', 'lastName' => 'Paredes Soto', 'email' => 'elena.paredes@demo.test', 'phone' => '900 333 444', 'role' => 'Docente', 'status' => 'Activo'],
            ['id' => 'st-4', 'documentType' => 'DNI', 'document' => '73094594', 'firstName' => 'Jorge', 'lastName' => 'Valdivia Núñez', 'email' => 'jorge.valdivia@demo.test', 'phone' => '900 444 555', 'role' => 'Director', 'status' => 'Activo'],
        ],
        'assignments' => [
            ['id' => 'as-1', 'staffId' => 'st-1', 'grade' => '1.º grado', 'section' => 'A', 'areas' => ['Comunicación', 'Ciencias Sociales']],
            ['id' => 'as-2', 'staffId' => 'st-2', 'grade' => '1.º grado', 'section' => 'B', 'areas' => ['Matemática', 'Ciencia y Tecnología']],
        ],
    ];
}

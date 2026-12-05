# Fase 0 — Línea base de pruebas

- `api/data.php` carga los años escolares en orden cronológico para conservar las restricciones de apertura.
- `tests/integration.php` espera HTTP 403 para el año cerrado, que el control de acceso rechaza antes de la validación de dominio.
- El encargo menciona 160 comprobaciones iniciales. El registro `evidencia/baseline-npm-test.txt` contiene 19 unitarias, 133 de integración y 7 de instalación, para un total verificable de 159. La verificación inicial también conserva los resultados de ESLint, TypeScript y Vite.
- La evidencia corregida `evidencia/correcciones-npm-test.txt` registra 426 comprobaciones, 267 más que las 159 observadas. El informe de Fase 8 detalla la distribución y la carga.

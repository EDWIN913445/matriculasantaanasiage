# Diagramas formales — Sistema de matrícula, I.E. Santa Ana

Fecha: 2026-12-05. Están en Mermaid, que GitHub, VS Code y la mayoría de visores Markdown muestran como gráficos. Se obtuvieron de una base creada con `database/migrate.php` (52 tablas) y de la estructura real de `api/` y `src/`.

## 1. Entidad-relación

### 1.1 Núcleo: matrícula, pagos, turno, cursos y horario

Notación *crow's foot*: `||` uno, `o|` cero o uno, `|{` uno o más, `o{` cero o más.

```mermaid
erDiagram
    school_years ||--o{ enrollments : "año"
    students ||--o{ enrollments : "se matricula"
    grades ||--|{ sections : "tiene"
    grades ||--o{ enrollments : "grado"
    sections ||--o{ enrollments : "sección actual"
    phases ||--o{ enrollments : "fase"
    guardians ||--o{ enrollments : "apoderado firmante"
    students ||--|{ student_guardians : ""
    guardians ||--o{ student_guardians : ""
    enrollments ||--|| payments : "pago único"
    payments ||--|{ payment_events : "bitácora (EXITO/RECHAZO)"
    school_years ||--o| payment_settings : "importe, QR, cuenta"
    enrollments ||--o| enrollment_shift_choices : "elección explícita"
    school_shifts ||--o{ enrollment_shift_choices : ""
    school_years ||--o{ school_shifts : ""
    sections ||--o{ section_shifts : ""
    school_shifts ||--o{ section_shifts : ""
    enrollments ||--o{ section_changes : "historial (Manual/Turno)"
    enrollments ||--o{ enrollment_status_history : "historial de estado"
    course_catalog ||--|{ courses : "ofertas por sección"
    sections ||--o{ courses : "oferta"
    enrollments ||--o{ course_registrations : "inscribe"
    courses ||--o{ course_registrations : ""
    courses o|--o{ schedule_blocks : "curso (NULL solo en legado)"
    sections ||--o{ schedule_blocks : ""
    staff ||--o{ schedule_blocks : "docente"
    school_years ||--o{ schedule_blocks : ""

    students { varchar id PK
        varchar code UK
        enum status "Activo/Retirado/Trasladado/Fallecido" }
    enrollments { varchar id PK
        varchar number UK
        varchar student_id FK
        varchar year_id FK
        varchar section_id FK
        enum status
        varchar active_student "generada: UK(active_student,year_id)" }
    payments { varchar id PK
        varchar enrollment_id FK "UK"
        enum status "PENDIENTE/CONFIRMADO"
        varchar operation_code UK
        varchar confirmed_by FK }
    payment_events { bigint id PK
        varchar payment_id FK
        varchar action
        enum result "EXITO/RECHAZO"
        varchar actor_id FK }
    enrollment_shift_choices { varchar enrollment_id PK
        varchar shift_id FK
        varchar section_id FK
        varchar actor_id FK
        timestamp chosen_at }
    course_catalog { varchar id PK
        varchar code UK "único global, sin mayúsculas"
        varchar legacy_code "código anterior no adoptado"
        enum status }
    courses { varchar id PK
        varchar section_id FK
        varchar catalog_id FK
        int hours "horas pedagógicas semanales" }
    schedule_blocks { varchar id PK
        varchar course_id FK
        varchar staff_id FK
        int weekday
        time start_time
        time end_time }
    course_registrations { varchar enrollment_id PK
        varchar course_id PK }
```

### 1.2 Acceso y seguridad

```mermaid
erDiagram
    local_users ||--o{ user_permissions : "p. ej. payments.confirm"
    local_users ||--o{ user_scopes : "año + sección"
    sections ||--o{ user_scopes : ""
    school_years ||--o{ user_scopes : ""
    local_users ||--o| student_accounts : "rol estudiante"
    students ||--o| student_accounts : "una cuenta por estudiante"
    local_users ||--o{ student_owners : ""
    students ||--o| student_owners : ""
    local_users { varchar id PK
        varchar username UK
        enum role "administrador, secretaria, docente, emisor, receptor, consulta, estudiante"
        int auth_version }
```

`security_audit` (bitácora general) y `login_attempts` (límite de intentos) no tienen claves foráneas. Guardan identificadores y la acción.

### 1.3 Relaciones completas (claves foráneas)

| Tabla | Columna | Referencia |
| --- | --- | --- |
| annual_vacancies | grade_id, year_id | grades, school_years |
| assignments | staff_id | staff |
| assignment_areas | assignment_id | assignments |
| attendance_months | section_id, year_id | sections, school_years |
| attendance_records | month_id, student_id | attendance_months, students |
| courses | catalog_id, section_id | course_catalog, sections |
| course_registrations | course_id, enrollment_id, registered_by | courses, enrollments, local_users |
| enrollments | grade_id, guardian_id, phase_id, section_id, student_id, year_id | grades, guardians, phases, sections, students, school_years |
| enrollment_shift_choices | actor_id, enrollment_id, section_id, shift_id | local_users, enrollments, sections, school_shifts |
| enrollment_status_history | enrollment_id | enrollments |
| grade_settings | grade_id | grades |
| non_teaching_days | year_id | school_years |
| payments | confirmed_by, enrollment_id, registered_by | local_users, enrollments, local_users |
| payment_events | actor_id, payment_id | local_users, payments |
| payment_settings | updated_by, year_id | local_users, school_years |
| payrolls | grade_id, section_id, year_id | grades, sections, school_years |
| payroll_deliveries | payroll_id, sent_by | payrolls, local_users |
| payroll_students | enrollment_id, payroll_id, student_id | enrollments, payrolls, students |
| rooms | site_id | institutions |
| schedule_blocks | course_id, section_id, staff_id, year_id | courses, sections, staff, school_years |
| school_shifts | year_id | school_years |
| school_time_slots | shift_id, year_id | school_shifts, school_years |
| school_week_config | year_id | school_years |
| school_year_settings | year_id | school_years |
| sections | grade_id | grades |
| section_changes | enrollment_id, new_section_id, previous_section_id | enrollments, sections, sections |
| section_rooms | room_id, section_id | rooms, sections |
| section_settings | section_id | sections |
| section_shifts | section_id, shift_id, year_id | sections, school_shifts, school_years |
| special_dates | year_id | school_years |
| student_accounts | student_id, user_id | students, local_users |
| student_addresses | student_id | students |
| student_guardians | guardian_id, student_id | guardians, students |
| student_owners | student_id, user_id | students, local_users |
| transfers | enrollment_id, institution_id, student_id | enrollments, external_institutions, students |
| transfer_documents | transfer_id | transfers |
| user_permissions | user_id | local_users |
| user_scopes | section_id, user_id, year_id | sections, local_users, school_years |

Tablas sin claves foráneas: `evaluation_periods`, `external_institutions`, `guardians`, `institutions`, `login_attempts`, `phases`, `security_audit`, `staff`, `vacancies` y las raíces (`grades`, `school_years`, `students`, `course_catalog`, `local_users`).

## 2. Componentes y migración hexagonal parcial

```mermaid
flowchart LR
    subgraph Navegador
        UI["SPA React + TypeScript<br/>src/pages, src/components"]
        SVC["Servicios cliente<br/>src/services (schoolApi, sessionClient)"]
        UI --> SVC
    end
    subgraph "Servidor PHP 8 (api/)"
        ROUTER["school.php<br/>enrutador ?resource=…"]
        SEC["security.php · session.php<br/>sesión, CSRF, rol, permiso, ámbito, bitácora"]
        HTTP["Http/*Controller<br/>ErroresHttp → 403/404/409/422"]
        COMP["Composicion.php<br/>ensambla casos de uso y adaptadores"]
        UC["Application/UseCases<br/>CrearMatricula, RegistrarPago, ConfirmarPago,<br/>ElegirTurno, InscribirCursos, ProgramarBloqueHorario…"]
        PORTS["Application/Ports<br/>repositorios, UnidadDeTrabajo, Auditoria, Autorizacion"]
        DOM["Domain/*<br/>reglas puras RN01–RN11"]
        MYSQL["Infrastructure/Mysql<br/>adaptadores PDO"]
        MEM["Infrastructure/InMemory<br/>adaptadores de prueba"]
        READ["Consultas de lectura y exportación<br/>report_queries, export_files, online_enrollment*"]
        LEGACY["Administración, catálogos y planificación<br/>administration.php, data.php, planning.php"]
        ROUTER --> SEC --> HTTP --> COMP --> UC
        UC --> DOM
        UC --> PORTS
        MYSQL -. implementa .-> PORTS
        MEM -. implementa .-> PORTS
        ROUTER --> READ
        ROUTER --> LEGACY
    end
    DB[("MariaDB<br/>ie_22627")]
    SVC -- "HTTPS JSON + X-CSRF-Token<br/>cookie IE22627SESSION" --> ROUTER
    MYSQL --> DB
    READ --> DB
    SEC --> DB
    LEGACY --> DB
    CLI["CLI database/<br/>migrate, create-admin, backup-check,<br/>report-schedule-links"] --> DB
```

En los módulos migrados, `Domain` desconoce la infraestructura y `Application` depende del dominio y de sus puertos. Los controladores delegan el ensamblaje a `Composicion.php`, incluidas las consultas de pagos y la resolución de cuentas del portal. Seguridad, la administración, la planificación y los reportes mantienen consultas directas a MariaDB. Las pruebas unitarias de los casos migrados usan `InMemory` con los mismos puertos (RNF05, RNF07).

## 3. Despliegue

```mermaid
flowchart TB
    subgraph Usuarios
        PC["Personal: navegador en PC de la I.E."]
        MOV["Estudiante / apoderado: navegador móvil"]
    end
    subgraph "Servidor de la institución (Windows + XAMPP o Linux)"
        AP["Apache 2.4 + TLS<br/>/ie-22627/ → dist/ (SPA, .htaccess)<br/>/ie-22627/api/ → PHP"]
        PHP["PHP 8.1+ (mod_php o FastCGI)<br/>IE22627_ENV=production"]
        MDB[("MariaDB 10.4+<br/>usuario operativo: SELECT/INSERT/UPDATE/DELETE")]
        BK["Tarea programada diaria<br/>database/backup-check.php → IE22627_BACKUP_DIR"]
        AP --> PHP --> MDB
        BK --> MDB
    end
    EXT[("Copia cifrada fuera del equipo")]
    PC -- HTTPS --> AP
    MOV -- HTTPS --> AP
    BK --> EXT
    QR["Yape / Plin (externo)<br/>sin integración: confirmación manual"]
    MOV -. paga con QR .-> QR
```

| Nodo | Requisito | Estado |
| --- | --- | --- |
| Apache con TLS | HTTPS obligatorio en `production` (RNF01) | Pendiente en el servidor real |
| PHP 8.1+ | Extensiones `pdo_mysql`, `mbstring`, `json`; opcache recomendado | Verificado en laboratorio (PHP 8.2.12) |
| MariaDB | Cuenta operativa sin DDL; migraciones con una cuenta administrativa | Verificado (`tests/installation.php`) |
| Respaldo | Diario, cifrado y fuera del equipo (RNF03) | Procedimiento documentado; programación pendiente |

Procedimientos: [MANUAL-INSTALACION.md](MANUAL-INSTALACION.md) y [PUESTA-EN-SERVICIO.md](PUESTA-EN-SERVICIO.md).

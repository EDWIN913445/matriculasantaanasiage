CREATE DATABASE IF NOT EXISTS ie_22627
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE ie_22627;

CREATE TABLE IF NOT EXISTS institutions (
  id VARCHAR(64) PRIMARY KEY,
  code VARCHAR(30) NOT NULL,
  name VARCHAR(180) NOT NULL,
  level VARCHAR(80) NOT NULL,
  management VARCHAR(160) NOT NULL,
  address VARCHAR(220) NOT NULL,
  district VARCHAR(120) NOT NULL,
  phone VARCHAR(40) NOT NULL,
  email VARCHAR(160) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS school_years (
  id VARCHAR(64) PRIMARY KEY,
  year_number INT NOT NULL,
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  payroll_close DATE NOT NULL,
  evaluation_type VARCHAR(100) NOT NULL,
  people INT NOT NULL DEFAULT 0,
  work_days INT NOT NULL DEFAULT 1,
  shift_name VARCHAR(80) NOT NULL,
  pedagogical_hours INT NOT NULL DEFAULT 1,
  status_name ENUM('Activo','Inactivo','Cerrado') NOT NULL DEFAULT 'Inactivo'
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS phases (
  id VARCHAR(64) PRIMARY KEY,
  code VARCHAR(20) NOT NULL,
  description VARCHAR(180) NOT NULL,
  from_date DATE NOT NULL,
  to_date DATE NOT NULL,
  attendance TINYINT(1) NOT NULL DEFAULT 0,
  status_name ENUM('Activo','Inactivo','Cerrado') NOT NULL DEFAULT 'Inactivo'
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS evaluation_periods (
  id VARCHAR(64) PRIMARY KEY,
  description VARCHAR(180) NOT NULL,
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  sort_order INT NOT NULL DEFAULT 0
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS grades (
  id VARCHAR(64) PRIMARY KEY,
  level_name VARCHAR(80) NOT NULL,
  grade_name VARCHAR(100) NOT NULL,
  sort_order INT NOT NULL DEFAULT 0
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS sections (
  id VARCHAR(64) PRIMARY KEY,
  grade_id VARCHAR(64) NOT NULL,
  level_name VARCHAR(80) NOT NULL,
  grade_name VARCHAR(100) NOT NULL,
  section_name VARCHAR(30) NOT NULL,
  classroom VARCHAR(100) NOT NULL,
  shift_name VARCHAR(80) NOT NULL,
  phase_name VARCHAR(100) NOT NULL,
  capacity INT NOT NULL DEFAULT 1,
  leader_name VARCHAR(180) NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  CONSTRAINT fk_sections_grade FOREIGN KEY (grade_id) REFERENCES grades(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS courses (
  id VARCHAR(64) PRIMARY KEY,
  section_id VARCHAR(64) NOT NULL,
  course_name VARCHAR(140) NOT NULL,
  hours INT NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  CONSTRAINT fk_courses_section FOREIGN KEY (section_id) REFERENCES sections(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS vacancies (
  id VARCHAR(64) PRIMARY KEY,
  grade_name VARCHAR(100) NOT NULL,
  regular_count INT NOT NULL DEFAULT 0,
  special_count INT NOT NULL DEFAULT 0
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS staff (
  id VARCHAR(64) PRIMARY KEY,
  document_type VARCHAR(40) NOT NULL,
  document_number VARCHAR(40) NOT NULL,
  first_name VARCHAR(120) NOT NULL,
  last_name VARCHAR(180) NOT NULL,
  email VARCHAR(160) NOT NULL,
  phone VARCHAR(40) NOT NULL,
  role_name VARCHAR(100) NOT NULL,
  status_name ENUM('Activo','Inactivo','Cerrado') NOT NULL DEFAULT 'Activo',
  UNIQUE KEY uq_staff_document (document_type, document_number)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS assignments (
  id VARCHAR(64) PRIMARY KEY,
  staff_id VARCHAR(64) NOT NULL,
  grade_name VARCHAR(100) NOT NULL,
  section_name VARCHAR(30) NOT NULL,
  CONSTRAINT fk_assignments_staff FOREIGN KEY (staff_id) REFERENCES staff(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS assignment_areas (
  assignment_id VARCHAR(64) NOT NULL,
  area_name VARCHAR(140) NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  PRIMARY KEY (assignment_id, area_name),
  CONSTRAINT fk_areas_assignment FOREIGN KEY (assignment_id) REFERENCES assignments(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Etapa 2: ampliación aditiva; todas las referencias preservan el historial.
CREATE TABLE IF NOT EXISTS grade_settings (
 grade_id VARCHAR(64) PRIMARY KEY, status_name ENUM('Activo','Inactivo','Cerrado') NOT NULL DEFAULT 'Activo',
 FOREIGN KEY (grade_id) REFERENCES grades(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS section_settings (
 section_id VARCHAR(64) PRIMARY KEY, status_name ENUM('Activo','Inactivo','Cerrado') NOT NULL DEFAULT 'Activo',
 FOREIGN KEY (section_id) REFERENCES sections(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS students (
 id VARCHAR(64) PRIMARY KEY, code VARCHAR(40) NOT NULL UNIQUE,
 document_type ENUM('DNI','Otro','Código') NOT NULL, document_number VARCHAR(40) NULL,
 first_name VARCHAR(120) NOT NULL, last_name VARCHAR(180) NOT NULL, birth_date DATE NOT NULL,
 sex ENUM('F','M','No especificado') NOT NULL DEFAULT 'No especificado',
 status ENUM('Activo','Retirado','Trasladado','Fallecido') NOT NULL DEFAULT 'Activo',
 disability VARCHAR(1000) NOT NULL DEFAULT '', employment VARCHAR(1000) NOT NULL DEFAULT '', additional_info VARCHAR(1000) NOT NULL DEFAULT '',
 version INT NOT NULL DEFAULT 1,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_student_document(document_type,document_number), INDEX ix_student_name(last_name,first_name)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS student_addresses (
 student_id VARCHAR(64) PRIMARY KEY, department VARCHAR(120) NOT NULL DEFAULT '', province VARCHAR(120) NOT NULL DEFAULT '', district VARCHAR(120) NOT NULL DEFAULT '', address VARCHAR(220) NOT NULL DEFAULT '',
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 FOREIGN KEY(student_id) REFERENCES students(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS guardians (
 id VARCHAR(64) PRIMARY KEY, name VARCHAR(180) NOT NULL, document VARCHAR(40) NOT NULL DEFAULT '', phone VARCHAR(40) NOT NULL DEFAULT '', email VARCHAR(160) NOT NULL DEFAULT '',
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS student_guardians (
 student_id VARCHAR(64) NOT NULL, guardian_id VARCHAR(64) NOT NULL, relationship VARCHAR(60) NOT NULL, is_primary TINYINT(1) NOT NULL DEFAULT 0,
 primary_student VARCHAR(64) GENERATED ALWAYS AS (CASE WHEN is_primary=1 THEN student_id ELSE NULL END) STORED,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(student_id,guardian_id), UNIQUE KEY uq_primary_guardian(primary_student),
 FOREIGN KEY(student_id) REFERENCES students(id), FOREIGN KEY(guardian_id) REFERENCES guardians(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS enrollments (
 id VARCHAR(64) PRIMARY KEY, number VARCHAR(40) NOT NULL UNIQUE,
 student_id VARCHAR(64) NOT NULL, year_id VARCHAR(64) NOT NULL, grade_id VARCHAR(64) NOT NULL, section_id VARCHAR(64) NOT NULL, phase_id VARCHAR(64) NOT NULL, guardian_id VARCHAR(64) NOT NULL,
 enrollment_date DATE NOT NULL, enrollment_type ENUM('Ingreso','Continuidad','Traslado') NOT NULL,
 observations VARCHAR(1000) NOT NULL DEFAULT '', exemptions VARCHAR(1000) NOT NULL DEFAULT '',
 status ENUM('Activo','Retirado','Trasladado','Fallecido') NOT NULL DEFAULT 'Activo',
 active_student VARCHAR(64) GENERATED ALWAYS AS (CASE WHEN status='Activo' THEN student_id ELSE NULL END) STORED,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_active_enrollment(active_student,year_id), INDEX ix_enrollment_section(year_id,section_id,status),
 FOREIGN KEY(student_id) REFERENCES students(id), FOREIGN KEY(year_id) REFERENCES school_years(id), FOREIGN KEY(grade_id) REFERENCES grades(id), FOREIGN KEY(section_id) REFERENCES sections(id), FOREIGN KEY(phase_id) REFERENCES phases(id), FOREIGN KEY(guardian_id) REFERENCES guardians(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS enrollment_status_history (
 id VARCHAR(64) PRIMARY KEY, enrollment_id VARCHAR(64) NOT NULL, previous_status VARCHAR(30) NULL, new_status VARCHAR(30) NOT NULL, reason VARCHAR(1000) NOT NULL, effective_date DATE NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 FOREIGN KEY(enrollment_id) REFERENCES enrollments(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS external_institutions (
 id VARCHAR(64) PRIMARY KEY, code VARCHAR(30) NOT NULL UNIQUE, name VARCHAR(180) NOT NULL, department VARCHAR(120) NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS transfers (
 id VARCHAR(64) PRIMARY KEY, student_id VARCHAR(64) NOT NULL, enrollment_id VARCHAR(64) NULL, institution_id VARCHAR(64) NOT NULL,
 type ENUM('Ingreso','Salida') NOT NULL, date DATE NOT NULL, resolution VARCHAR(180) NOT NULL, observations VARCHAR(1000) NOT NULL DEFAULT '', status ENUM('Registrado','Aplicado') NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 FOREIGN KEY(student_id) REFERENCES students(id), FOREIGN KEY(enrollment_id) REFERENCES enrollments(id), FOREIGN KEY(institution_id) REFERENCES external_institutions(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS transfer_documents (
 transfer_id VARCHAR(64) NOT NULL, document_type VARCHAR(60) NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(transfer_id,document_type), FOREIGN KEY(transfer_id) REFERENCES transfers(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS section_changes (
 id VARCHAR(64) PRIMARY KEY, enrollment_id VARCHAR(64) NOT NULL, previous_section_id VARCHAR(64) NOT NULL, new_section_id VARCHAR(64) NOT NULL,
 date DATE NOT NULL, resolution VARCHAR(180) NOT NULL, observations VARCHAR(1000) NOT NULL DEFAULT '',
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 FOREIGN KEY(enrollment_id) REFERENCES enrollments(id), FOREIGN KEY(previous_section_id) REFERENCES sections(id), FOREIGN KEY(new_section_id) REFERENCES sections(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS payrolls (
 id VARCHAR(64) PRIMARY KEY, number VARCHAR(40) NOT NULL UNIQUE, year_id VARCHAR(64) NOT NULL, grade_id VARCHAR(64) NOT NULL, section_id VARCHAR(64) NOT NULL,
 type ENUM('Regular','Adicional') NOT NULL, version INT NOT NULL, responsible VARCHAR(180) NOT NULL, resolution VARCHAR(180) NOT NULL, date DATE NOT NULL, status VARCHAR(30) NOT NULL DEFAULT 'Generada',
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_payroll_version(year_id,section_id,type,version),
 FOREIGN KEY(year_id) REFERENCES school_years(id), FOREIGN KEY(grade_id) REFERENCES grades(id), FOREIGN KEY(section_id) REFERENCES sections(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS payroll_students (
 payroll_id VARCHAR(64) NOT NULL, enrollment_id VARCHAR(64) NOT NULL, student_id VARCHAR(64) NOT NULL, student_code VARCHAR(40) NOT NULL, student_name VARCHAR(310) NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(payroll_id,student_id), FOREIGN KEY(payroll_id) REFERENCES payrolls(id), FOREIGN KEY(enrollment_id) REFERENCES enrollments(id), FOREIGN KEY(student_id) REFERENCES students(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS attendance_months (
 id VARCHAR(64) PRIMARY KEY, year_id VARCHAR(64) NOT NULL, section_id VARCHAR(64) NOT NULL, month INT NOT NULL, closed_at DATETIME NULL, version INT NOT NULL DEFAULT 1,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_attendance_month(year_id,section_id,month), FOREIGN KEY(year_id) REFERENCES school_years(id), FOREIGN KEY(section_id) REFERENCES sections(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS non_teaching_days (
 year_id VARCHAR(64) NOT NULL, date DATE NOT NULL, reason VARCHAR(180) NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(year_id,date), FOREIGN KEY(year_id) REFERENCES school_years(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS attendance_records (
 id VARCHAR(64) PRIMARY KEY, month_id VARCHAR(64) NOT NULL, student_id VARCHAR(64) NOT NULL, date DATE NOT NULL,
 state ENUM('A','F','T','FJ','TJ','NA','SM','TR','RE','FA') NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_student_attendance(student_id,date), INDEX ix_attendance_month(month_id), FOREIGN KEY(month_id) REFERENCES attendance_months(id), FOREIGN KEY(student_id) REFERENCES students(id)
) ENGINE=InnoDB;

-- Etapa 3: catálogos y relaciones aditivas; no se reemplazan aulas/turnos de texto.
CREATE TABLE IF NOT EXISTS rooms (
 id VARCHAR(64) PRIMARY KEY, code VARCHAR(40) NOT NULL, name VARCHAR(100) NOT NULL,
 type VARCHAR(80) NOT NULL, site_id VARCHAR(64) NOT NULL, capacity INT NOT NULL,
 status ENUM('Activo','Inactivo') NOT NULL DEFAULT 'Activo',
 UNIQUE KEY uq_room_site(site_id,code), FOREIGN KEY(site_id) REFERENCES institutions(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS school_shifts (
 id VARCHAR(64) PRIMARY KEY, year_id VARCHAR(64) NOT NULL, name VARCHAR(80) NOT NULL,
 start_time TIME NOT NULL, end_time TIME NOT NULL, status ENUM('Activo','Inactivo') NOT NULL DEFAULT 'Activo',
 UNIQUE KEY uq_shift_year(year_id,name), FOREIGN KEY(year_id) REFERENCES school_years(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS section_rooms (
 section_id VARCHAR(64) PRIMARY KEY, room_id VARCHAR(64) NOT NULL,
 FOREIGN KEY(section_id) REFERENCES sections(id), FOREIGN KEY(room_id) REFERENCES rooms(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS section_shifts (
 section_id VARCHAR(64) NOT NULL, year_id VARCHAR(64) NOT NULL, shift_id VARCHAR(64) NOT NULL,
 PRIMARY KEY(section_id,year_id), FOREIGN KEY(section_id) REFERENCES sections(id),
 FOREIGN KEY(year_id) REFERENCES school_years(id), FOREIGN KEY(shift_id) REFERENCES school_shifts(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS special_dates (
 id VARCHAR(64) PRIMARY KEY, year_id VARCHAR(64) NOT NULL, date DATE NOT NULL,
 description VARCHAR(180) NOT NULL, type VARCHAR(80) NOT NULL, teaching TINYINT(1) NOT NULL,
 status ENUM('Activo','Retirado') NOT NULL DEFAULT 'Activo',
 UNIQUE KEY uq_special_date(year_id,date), FOREIGN KEY(year_id) REFERENCES school_years(id)
) ENGINE=InnoDB;
INSERT INTO special_dates(id,year_id,date,description,type,teaching)
 SELECT CONCAT('legacy-',MD5(CONCAT(n.year_id,n.date))),n.year_id,n.date,n.reason,'Día no lectivo',0
 FROM non_teaching_days n WHERE NOT EXISTS(SELECT 1 FROM special_dates d WHERE d.year_id=n.year_id AND d.date=n.date);
CREATE TABLE IF NOT EXISTS schedule_blocks (
 id VARCHAR(64) PRIMARY KEY, year_id VARCHAR(64) NOT NULL, staff_id VARCHAR(64) NOT NULL,
 section_id VARCHAR(64) NOT NULL, area_name VARCHAR(140) NOT NULL, weekday INT NOT NULL,
 start_time TIME NOT NULL, end_time TIME NOT NULL,
 FOREIGN KEY(year_id) REFERENCES school_years(id), FOREIGN KEY(staff_id) REFERENCES staff(id),
 FOREIGN KEY(section_id) REFERENCES sections(id), INDEX ix_schedule(year_id,weekday,start_time,end_time)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS local_users (
 id VARCHAR(64) PRIMARY KEY, username VARCHAR(80) NOT NULL UNIQUE, display_name VARCHAR(100) NOT NULL,
 password_hash VARCHAR(255) NOT NULL, role ENUM('emisor','receptor','consulta') NOT NULL,
 active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS payroll_deliveries (
 payroll_id VARCHAR(64) PRIMARY KEY, sent_by VARCHAR(64) NOT NULL, sent_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(payroll_id) REFERENCES payrolls(id), FOREIGN KEY(sent_by) REFERENCES local_users(id)
) ENGINE=InnoDB;

-- Operative access and annual planning. Additive and safe to apply repeatedly.
ALTER TABLE local_users MODIFY role ENUM('administrador','secretaria','docente','emisor','receptor','consulta','estudiante') NOT NULL;
ALTER TABLE local_users ADD COLUMN IF NOT EXISTS auth_version INT NOT NULL DEFAULT 1;
ALTER TABLE rooms ADD COLUMN IF NOT EXISTS location VARCHAR(180) NOT NULL DEFAULT '';
ALTER TABLE rooms ADD COLUMN IF NOT EXISTS surface_m2 DECIMAL(10,2) NULL;
ALTER TABLE rooms ADD COLUMN IF NOT EXISTS physical_condition ENUM('Bueno','Regular','Malo') NULL;
CREATE TABLE IF NOT EXISTS user_scopes (
 user_id VARCHAR(64) NOT NULL, year_id VARCHAR(64) NOT NULL, section_id VARCHAR(64) NOT NULL,
 PRIMARY KEY(user_id,year_id,section_id), FOREIGN KEY(user_id) REFERENCES local_users(id),
 FOREIGN KEY(year_id) REFERENCES school_years(id), FOREIGN KEY(section_id) REFERENCES sections(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS user_permissions (
 user_id VARCHAR(64) NOT NULL, permission VARCHAR(60) NOT NULL, PRIMARY KEY(user_id,permission), FOREIGN KEY(user_id) REFERENCES local_users(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS student_owners (
 student_id VARCHAR(64) PRIMARY KEY, user_id VARCHAR(64) NOT NULL,
 FOREIGN KEY(student_id) REFERENCES students(id), FOREIGN KEY(user_id) REFERENCES local_users(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS login_attempts (
 bucket CHAR(64) PRIMARY KEY, attempts INT NOT NULL DEFAULT 0, window_start BIGINT NOT NULL
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS security_audit (
 id BIGINT AUTO_INCREMENT PRIMARY KEY, occurred_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 actor_id VARCHAR(64) NULL, action VARCHAR(80) NOT NULL, target_id VARCHAR(80) NOT NULL DEFAULT '',
 INDEX ix_audit_time(occurred_at)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS annual_vacancies (
 year_id VARCHAR(64) NOT NULL, grade_id VARCHAR(64) NOT NULL, regular_count INT UNSIGNED NOT NULL DEFAULT 0, special_count INT UNSIGNED NOT NULL DEFAULT 0,
 PRIMARY KEY(year_id,grade_id), FOREIGN KEY(year_id) REFERENCES school_years(id), FOREIGN KEY(grade_id) REFERENCES grades(id)
) ENGINE=InnoDB;
INSERT IGNORE INTO annual_vacancies(year_id,grade_id,regular_count,special_count)
 SELECT y.id,g.id,v.regular_count,v.special_count FROM vacancies v JOIN grades g ON g.grade_name=v.grade_name JOIN school_years y ON y.year_number=2026;
CREATE TABLE IF NOT EXISTS school_week_config (
 year_id VARCHAR(64) PRIMARY KEY, work_days VARCHAR(20) NOT NULL, pedagogical_minutes INT NOT NULL DEFAULT 45,
 FOREIGN KEY(year_id) REFERENCES school_years(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS school_time_slots (
 id VARCHAR(64) PRIMARY KEY, year_id VARCHAR(64) NOT NULL, shift_id VARCHAR(64) NOT NULL, weekday INT NOT NULL,
 kind ENUM('Clase','Recreo') NOT NULL, start_time TIME NOT NULL, end_time TIME NOT NULL,
 FOREIGN KEY(year_id) REFERENCES school_years(id), FOREIGN KEY(shift_id) REFERENCES school_shifts(id), INDEX ix_slots(year_id,weekday,start_time)
) ENGINE=InnoDB;

-- Fases 3 a 6 (2026-12): pagos por QR, portal del estudiante, elección de turno, inscripción a cursos
-- y vínculo de los bloques horarios con el curso. Cambios aditivos e idempotentes.
ALTER TABLE local_users MODIFY role ENUM('administrador','secretaria','docente','emisor','receptor','consulta','estudiante') NOT NULL;
ALTER TABLE courses ADD COLUMN IF NOT EXISTS code VARCHAR(20) NULL;
ALTER TABLE courses ADD COLUMN IF NOT EXISTS status ENUM('Activo','Inactivo') NOT NULL DEFAULT 'Activo';
ALTER TABLE courses ADD UNIQUE INDEX IF NOT EXISTS uq_course_code(section_id,code);
ALTER TABLE section_changes ADD COLUMN IF NOT EXISTS origin ENUM('Manual','Turno') NOT NULL DEFAULT 'Manual';
ALTER TABLE schedule_blocks ADD COLUMN IF NOT EXISTS course_id VARCHAR(64) NULL;
ALTER TABLE schedule_blocks ADD CONSTRAINT fk_schedule_course FOREIGN KEY IF NOT EXISTS (course_id) REFERENCES courses(id) ON DELETE SET NULL;
UPDATE schedule_blocks b SET b.course_id=(SELECT MIN(c.id) FROM courses c WHERE c.section_id=b.section_id AND c.course_name=b.area_name AND c.status='Activo' HAVING COUNT(*)=1) WHERE b.course_id IS NULL;
CREATE TABLE IF NOT EXISTS school_year_settings (
 year_id VARCHAR(64) PRIMARY KEY, classes_start_date DATE NULL,
 FOREIGN KEY(year_id) REFERENCES school_years(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS payment_settings (
 year_id VARCHAR(64) PRIMARY KEY, amount DECIMAL(10,2) NULL, qr_image MEDIUMTEXT NULL,
 account_label VARCHAR(160) NOT NULL DEFAULT '', instructions VARCHAR(500) NOT NULL DEFAULT '',
 updated_by VARCHAR(64) NULL, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 FOREIGN KEY(year_id) REFERENCES school_years(id), FOREIGN KEY(updated_by) REFERENCES local_users(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS payments (
 id VARCHAR(64) PRIMARY KEY, enrollment_id VARCHAR(64) NOT NULL, amount DECIMAL(10,2) NULL,
 method ENUM('Yape','Plin') NULL, operation_code VARCHAR(40) NULL,
 status ENUM('PENDIENTE','CONFIRMADO') NOT NULL DEFAULT 'PENDIENTE',
 registered_by VARCHAR(64) NULL, registered_at DATETIME NULL, confirmed_by VARCHAR(64) NULL, confirmed_at DATETIME NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_payment_enrollment(enrollment_id), UNIQUE KEY uq_payment_operation(operation_code),
 FOREIGN KEY(enrollment_id) REFERENCES enrollments(id), FOREIGN KEY(registered_by) REFERENCES local_users(id),
 FOREIGN KEY(confirmed_by) REFERENCES local_users(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS payment_events (
 id BIGINT AUTO_INCREMENT PRIMARY KEY, payment_id VARCHAR(64) NOT NULL,
 action ENUM('CREADO','REGISTRADO','MODIFICADO','CONFIRMADO','ANULADO') NOT NULL,
 actor_id VARCHAR(64) NULL, detail VARCHAR(500) NOT NULL DEFAULT '', occurred_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(payment_id) REFERENCES payments(id), FOREIGN KEY(actor_id) REFERENCES local_users(id), INDEX ix_payment_events(payment_id,id)
) ENGINE=InnoDB;
INSERT INTO payments(id,enrollment_id)
 SELECT CONCAT('pay-',MD5(e.id)),e.id FROM enrollments e WHERE NOT EXISTS(SELECT 1 FROM payments p WHERE p.enrollment_id=e.id);
CREATE TABLE IF NOT EXISTS student_accounts (
 user_id VARCHAR(64) PRIMARY KEY, student_id VARCHAR(64) NOT NULL,
 UNIQUE KEY uq_student_account(student_id),
 FOREIGN KEY(user_id) REFERENCES local_users(id), FOREIGN KEY(student_id) REFERENCES students(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS course_registrations (
 enrollment_id VARCHAR(64) NOT NULL, course_id VARCHAR(64) NOT NULL,
 registered_by VARCHAR(64) NULL, registered_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(enrollment_id,course_id),
 FOREIGN KEY(enrollment_id) REFERENCES enrollments(id), FOREIGN KEY(course_id) REFERENCES courses(id),
 FOREIGN KEY(registered_by) REFERENCES local_users(id)
) ENGINE=InnoDB;
-- Correcciones de auditoría: selección explícita, sin inferir decisiones del legado.
CREATE TABLE IF NOT EXISTS enrollment_shift_choices (
 enrollment_id VARCHAR(64) PRIMARY KEY, section_id VARCHAR(64) NOT NULL, shift_id VARCHAR(64) NOT NULL,
 actor_id VARCHAR(64) NULL, chosen_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(enrollment_id) REFERENCES enrollments(id), FOREIGN KEY(section_id) REFERENCES sections(id),
 FOREIGN KEY(shift_id) REFERENCES school_shifts(id), FOREIGN KEY(actor_id) REFERENCES local_users(id)
) ENGINE=InnoDB;
ALTER TABLE payment_events ADD COLUMN IF NOT EXISTS result ENUM('EXITO','RECHAZO') NOT NULL DEFAULT 'EXITO';
ALTER TABLE payment_events MODIFY action VARCHAR(40) NOT NULL;

CREATE TABLE IF NOT EXISTS course_catalog (
 id VARCHAR(64) PRIMARY KEY, code VARCHAR(20) COLLATE utf8mb4_unicode_ci NULL,
 course_name VARCHAR(140) NOT NULL, status ENUM('Activo','Inactivo') NOT NULL DEFAULT 'Activo',
 UNIQUE KEY uq_catalog_code(code)
) ENGINE=InnoDB;
ALTER TABLE courses ADD COLUMN IF NOT EXISTS catalog_id VARCHAR(64) NULL;
ALTER TABLE courses ADD CONSTRAINT fk_offer_catalog FOREIGN KEY IF NOT EXISTS (catalog_id) REFERENCES course_catalog(id);
-- No fusionar cursos por nombre o código: los duplicados se conservan pendientes, sin inventar códigos.
-- H07/RN10: el código anterior que no se adopta (duplicado) se conserva en legacy_code y se reporta.
ALTER TABLE course_catalog ADD COLUMN IF NOT EXISTS legacy_code VARCHAR(20) NULL;
INSERT INTO course_catalog(id,code,course_name,status,legacy_code)
 SELECT c.id,CASE WHEN c.code IS NOT NULL AND TRIM(c.code)<>'' AND
 (SELECT COUNT(*) FROM courses other WHERE LOWER(TRIM(other.code))=LOWER(TRIM(c.code)))=1
 AND NOT EXISTS(SELECT 1 FROM course_catalog known WHERE known.code=TRIM(c.code)) THEN TRIM(c.code) ELSE NULL END,
 c.course_name,c.status,NULLIF(TRIM(c.code),'') FROM courses c WHERE c.catalog_id IS NULL AND NOT EXISTS(SELECT 1 FROM course_catalog k WHERE k.id=c.id);
UPDATE courses c SET catalog_id=c.id WHERE catalog_id IS NULL AND EXISTS(SELECT 1 FROM course_catalog k WHERE k.id=c.id);
-- El espejo courses.code refleja el catálogo: un código duplicado no adoptado queda solo en legacy_code.
UPDATE courses c JOIN course_catalog k ON k.id=c.catalog_id SET c.code=k.code WHERE NOT (c.code <=> k.code);

-- Correcciones 2026-12-05: pagador declarado y verificado, referencia única, confirmación automática
-- por pasarela (idempotente) y coherencia sección–turno–cursos. Cambios aditivos e idempotentes.
ALTER TABLE payments ADD COLUMN IF NOT EXISTS reference VARCHAR(40) NULL;
UPDATE payments p JOIN enrollments e ON e.id=p.enrollment_id JOIN school_years y ON y.id=e.year_id
 SET p.reference=CONCAT('MAT-',y.year_number,'-',UPPER(LEFT(MD5(CONCAT(p.id,'|referencia')),8))) WHERE p.reference IS NULL;
ALTER TABLE payments ADD UNIQUE INDEX IF NOT EXISTS uq_payment_reference(reference);
-- Pagador DECLARADO por quien reporta la operación (puede no ser el apoderado de la ficha).
ALTER TABLE payments ADD COLUMN IF NOT EXISTS payer_name VARCHAR(160) NULL;
ALTER TABLE payments ADD COLUMN IF NOT EXISTS payer_relationship VARCHAR(40) NULL;
ALTER TABLE payments ADD COLUMN IF NOT EXISTS payer_guardian_id VARCHAR(64) NULL;
ALTER TABLE payments ADD CONSTRAINT fk_payment_payer_guardian FOREIGN KEY IF NOT EXISTS (payer_guardian_id) REFERENCES guardians(id) ON DELETE SET NULL;
ALTER TABLE payments ADD COLUMN IF NOT EXISTS reported_channel ENUM('Secretaria','Portal','Pasarela') NULL;
UPDATE payments p LEFT JOIN local_users u ON u.id=p.registered_by
 SET p.reported_channel=CASE WHEN u.role='estudiante' THEN 'Portal' ELSE 'Secretaria' END
 WHERE p.reported_channel IS NULL AND p.operation_code IS NOT NULL;
-- Datos VERIFICADOS por el personal (manual) o informados por la pasarela.
ALTER TABLE payments ADD COLUMN IF NOT EXISTS verification_method ENUM('Manual','Pasarela') NULL;
ALTER TABLE payments ADD COLUMN IF NOT EXISTS verified_payer_name VARCHAR(160) NULL;
ALTER TABLE payments ADD COLUMN IF NOT EXISTS verified_amount DECIMAL(10,2) NULL;
ALTER TABLE payments ADD COLUMN IF NOT EXISTS verification_note VARCHAR(300) NULL;
ALTER TABLE payments ADD COLUMN IF NOT EXISTS provider VARCHAR(40) NULL;
ALTER TABLE payments ADD COLUMN IF NOT EXISTS provider_payment_id VARCHAR(80) NULL;
-- Las confirmaciones anteriores fueron manuales; no se inventa el pagador verificado.
UPDATE payments SET verification_method='Manual' WHERE status='CONFIRMADO' AND verification_method IS NULL;
CREATE TABLE IF NOT EXISTS payment_notifications (
 id BIGINT AUTO_INCREMENT PRIMARY KEY, provider VARCHAR(40) NOT NULL, event_id VARCHAR(120) NOT NULL,
 payload_sha256 CHAR(64) NOT NULL, reference VARCHAR(40) NULL, payment_id VARCHAR(64) NULL,
 amount DECIMAL(10,2) NULL, currency CHAR(3) NULL, outcome VARCHAR(30) NOT NULL, detail VARCHAR(300) NOT NULL DEFAULT '',
 times_received INT NOT NULL DEFAULT 1, received_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, last_received_at TIMESTAMP NULL,
 UNIQUE KEY uq_notification_event(provider,event_id), INDEX ix_notification_payment(payment_id,id),
 FOREIGN KEY(payment_id) REFERENCES payments(id)
) ENGINE=InnoDB;
-- Historial de inscripciones retiradas (cambio de sección o de turno); no se borra la trazabilidad.
CREATE TABLE IF NOT EXISTS course_registration_history (
 id BIGINT AUTO_INCREMENT PRIMARY KEY, enrollment_id VARCHAR(64) NOT NULL, course_id VARCHAR(64) NOT NULL,
 course_name VARCHAR(140) NOT NULL, section_id VARCHAR(64) NULL, registered_by VARCHAR(64) NULL, registered_at TIMESTAMP NULL,
 removed_by VARCHAR(64) NULL, removed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, reason VARCHAR(300) NOT NULL,
 FOREIGN KEY(enrollment_id) REFERENCES enrollments(id), INDEX ix_registration_history(enrollment_id,id)
) ENGINE=InnoDB;
-- Regularización de matrículas que quedaron con cursos o turno de una sección anterior.
INSERT INTO course_registration_history(enrollment_id,course_id,course_name,section_id,registered_by,registered_at,reason)
 SELECT r.enrollment_id,r.course_id,c.course_name,c.section_id,r.registered_by,r.registered_at,'Regularización: curso de una sección anterior'
 FROM course_registrations r JOIN enrollments e ON e.id=r.enrollment_id JOIN courses c ON c.id=r.course_id WHERE c.section_id<>e.section_id;
DELETE r FROM course_registrations r JOIN enrollments e ON e.id=r.enrollment_id JOIN courses c ON c.id=r.course_id WHERE c.section_id<>e.section_id;
UPDATE enrollment_shift_choices ch JOIN enrollments e ON e.id=ch.enrollment_id
 JOIN section_shifts ss ON ss.section_id=e.section_id AND ss.year_id=e.year_id
 SET ch.section_id=e.section_id,ch.shift_id=ss.shift_id
 WHERE ch.section_id<>e.section_id AND EXISTS(SELECT 1 FROM section_changes sc WHERE sc.enrollment_id=e.id AND sc.origin='Manual' AND sc.new_section_id=e.section_id);
DELETE ch FROM enrollment_shift_choices ch JOIN enrollments e ON e.id=ch.enrollment_id WHERE ch.section_id<>e.section_id;

-- Estado FALLIDO del pago (2026-12-05): el personal marca como fallida una operación que no se pudo
-- verificar (con motivo). La matrícula sigue vigente; turno y cursos exigen el pago CONFIRMADO.
ALTER TABLE payments MODIFY status ENUM('PENDIENTE','CONFIRMADO','FALLIDO') NOT NULL DEFAULT 'PENDIENTE';
ALTER TABLE payments ADD COLUMN IF NOT EXISTS failure_reason VARCHAR(300) NULL;
ALTER TABLE payments ADD COLUMN IF NOT EXISTS failed_by VARCHAR(64) NULL;
ALTER TABLE payments ADD COLUMN IF NOT EXISTS failed_at DATETIME NULL;

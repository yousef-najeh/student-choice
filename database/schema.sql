-- NextStep / Student Choice database schema (MySQL / MariaDB).
--
-- Every statement is CREATE TABLE IF NOT EXISTS, so it only creates what's
-- missing. Databases from earlier versions are brought up to date by
-- src/Setup/Migrator.php, which `php bin/setup.php` runs after this file.
-- Tables are listed in foreign-key order.

CREATE TABLE IF NOT EXISTS `users` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `email_verified_at` timestamp NULL DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('student','admin') NOT NULL DEFAULT 'student',
  `is_banned` tinyint(1) NOT NULL DEFAULT 0,
  `banned_reason` varchar(255) DEFAULT NULL,
  `banned_at` timestamp NULL DEFAULT NULL,
  `remember_token` varchar(100) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `users_email_unique` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bearer tokens for the API. A client holds "<id>|<plaintext>"; only the sha256
-- of the plaintext is stored (see src/Core/Auth.php).
CREATE TABLE IF NOT EXISTS `personal_access_tokens` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `tokenable_type` varchar(255) NOT NULL,
  `tokenable_id` bigint unsigned NOT NULL,
  `name` text NOT NULL,
  `token` varchar(64) NOT NULL,
  `abilities` text,
  `last_used_at` timestamp NULL DEFAULT NULL,
  `expires_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `personal_access_tokens_token_unique` (`token`),
  KEY `personal_access_tokens_tokenable_type_tokenable_id_index` (`tokenable_type`,`tokenable_id`),
  KEY `personal_access_tokens_expires_at_index` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `regions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `regions_name_unique` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cities` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `region_id` bigint unsigned NOT NULL,
  `name` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `cities_region_id_name_unique` (`region_id`,`name`),
  CONSTRAINT `cities_region_id_foreign` FOREIGN KEY (`region_id`) REFERENCES `regions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `degree_levels` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `degree_levels_name_unique` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `fields_of_study` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `fields_of_study_name_unique` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- `code` is the stable id the frontend uses (NextStep's STREAMS ids, e.g. "scientific").
CREATE TABLE IF NOT EXISTS `tawjihi_branches` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(32) DEFAULT NULL,
  `name` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `tawjihi_branches_name_unique` (`name`),
  UNIQUE KEY `tawjihi_branches_code_unique` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A university or college. `slug` is NextStep's id for the seeded ones ("najah"),
-- used only so re-running setup doesn't add them twice. `area` is the
-- universities page filter; `strengths` is a JSON array of strings.
CREATE TABLE IF NOT EXISTS `institutions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `slug` varchar(64) DEFAULT NULL,
  `name` varchar(255) NOT NULL,
  `institution_type` varchar(255) DEFAULT NULL,
  `official_website` varchar(255) DEFAULT NULL,
  `area` enum('westbank','gaza') DEFAULT NULL,
  `city_id` bigint unsigned DEFAULT NULL,
  `founded` smallint unsigned DEFAULT NULL,
  `summary` text,
  `strengths` text,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `institutions_slug_unique` (`slug`),
  KEY `institutions_city_id_foreign` (`city_id`),
  CONSTRAINT `institutions_city_id_foreign` FOREIGN KEY (`city_id`) REFERENCES `cities` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One physical branch of an institution, located in one city. Informational:
-- the catalog uses institutions.city_id for a university's city.
CREATE TABLE IF NOT EXISTS `campuses` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `institution_id` bigint unsigned NOT NULL,
  `city_id` bigint unsigned NOT NULL,
  `name` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `campuses_institution_id_city_id_unique` (`institution_id`,`city_id`),
  KEY `campuses_city_id_foreign` (`city_id`),
  CONSTRAINT `campuses_city_id_foreign` FOREIGN KEY (`city_id`) REFERENCES `cities` (`id`) ON DELETE CASCADE,
  CONSTRAINT `campuses_institution_id_foreign` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `faculties` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `institution_id` bigint unsigned NOT NULL,
  `name` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `faculties_institution_id_name_unique` (`institution_id`,`name`),
  CONSTRAINT `faculties_institution_id_foreign` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A major as a subject (e.g. Medicine), what NextStep shows as a major card.
-- Where it's taught, and the per-university details, live in major_offerings.
-- `careers`, `desires` and `skills` are JSON arrays; desires/skills hold the
-- codes from config/nextstep.php. `interests` is the older list `desires`
-- replaced, kept but no longer read. `slug` is NextStep's id for seeded majors.
CREATE TABLE IF NOT EXISTS `majors` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `slug` varchar(64) DEFAULT NULL,
  `name` varchar(255) NOT NULL,
  `degree_level_id` bigint unsigned DEFAULT NULL,
  `field_of_study_id` bigint unsigned DEFAULT NULL,
  `icon` varchar(16) DEFAULT NULL,
  `summary` text,
  `study_duration_text` varchar(255) DEFAULT NULL,
  `min_gpa_to_apply` decimal(5,2) DEFAULT NULL,
  `cost_level` enum('low','medium','high') DEFAULT NULL,
  `careers` text,
  `interests` text,
  `desires` text,
  `skills` text,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `majors_slug_unique` (`slug`),
  KEY `majors_degree_level_id_foreign` (`degree_level_id`),
  KEY `majors_field_of_study_id_foreign` (`field_of_study_id`),
  CONSTRAINT `majors_degree_level_id_foreign` FOREIGN KEY (`degree_level_id`) REFERENCES `degree_levels` (`id`) ON DELETE SET NULL,
  CONSTRAINT `majors_field_of_study_id_foreign` FOREIGN KEY (`field_of_study_id`) REFERENCES `fields_of_study` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A major as taught at one university, with that university's own details
-- (all optional; filled by the catalog import from database/majors.xlsx).
-- The credit-hour price is in dinars or shekels, as the university charges.
CREATE TABLE IF NOT EXISTS `major_offerings` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `major_id` bigint unsigned NOT NULL,
  `institution_id` bigint unsigned NOT NULL,
  `faculty_id` bigint unsigned DEFAULT NULL,
  `credit_hour_price` decimal(8,2) DEFAULT NULL,
  `price_currency` enum('JOD','ILS') NOT NULL DEFAULT 'JOD',
  `credit_hours` int unsigned DEFAULT NULL,
  `admission_average` decimal(5,2) DEFAULT NULL,
  `admission_link` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `major_offerings_unique` (`major_id`,`institution_id`),
  KEY `major_offerings_institution_id_foreign` (`institution_id`),
  KEY `major_offerings_faculty_id_foreign` (`faculty_id`),
  CONSTRAINT `major_offerings_faculty_id_foreign` FOREIGN KEY (`faculty_id`) REFERENCES `faculties` (`id`) ON DELETE SET NULL,
  CONSTRAINT `major_offerings_institution_id_foreign` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `major_offerings_major_id_foreign` FOREIGN KEY (`major_id`) REFERENCES `majors` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The tawjihi branches (NextStep "streams") a major accepts. No rows = open to every branch.
CREATE TABLE IF NOT EXISTS `major_tawjihi_branch` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `major_id` bigint unsigned NOT NULL,
  `tawjihi_branch_id` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `major_branch_unique` (`major_id`,`tawjihi_branch_id`),
  KEY `major_tawjihi_branch_tawjihi_branch_id_foreign` (`tawjihi_branch_id`),
  CONSTRAINT `major_tawjihi_branch_major_id_foreign` FOREIGN KEY (`major_id`) REFERENCES `majors` (`id`) ON DELETE CASCADE,
  CONSTRAINT `major_tawjihi_branch_tawjihi_branch_id_foreign` FOREIGN KEY (`tawjihi_branch_id`) REFERENCES `tawjihi_branches` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `scholarships` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `description` text,
  `discount_percentage` decimal(5,2) DEFAULT NULL,
  `eligibility_notes` text,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per student (admin accounts have none). Scholarships are attached
-- through it. `desires_result` ({desire code: percent}) and `skills_result`
-- ({top: [skill codes], percents: {skill code: percent}}) are the student's latest optional test results, reused
-- by the guidance test. Assessment answers are stored per attempt in `assessments`.
CREATE TABLE IF NOT EXISTS `student_profiles` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `desires_result` text,
  `skills_result` text,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `student_profiles_user_id_unique` (`user_id`),
  CONSTRAINT `student_profiles_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Scholarships are held by students, not tied to any major.
CREATE TABLE IF NOT EXISTS `student_scholarships` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `student_profile_id` bigint unsigned NOT NULL,
  `scholarship_id` bigint unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `student_scholarship_unique` (`student_profile_id`,`scholarship_id`),
  KEY `student_scholarships_scholarship_id_foreign` (`scholarship_id`),
  CONSTRAINT `student_scholarships_scholarship_id_foreign` FOREIGN KEY (`scholarship_id`) REFERENCES `scholarships` (`id`) ON DELETE CASCADE,
  CONSTRAINT `student_scholarships_student_profile_id_foreign` FOREIGN KEY (`student_profile_id`) REFERENCES `student_profiles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `support_tickets` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `subject` varchar(255) NOT NULL,
  `message` text NOT NULL,
  `admin_reply` text,
  `status` enum('open','answered','closed') NOT NULL DEFAULT 'open',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `support_tickets_user_id_foreign` (`user_id`),
  CONSTRAINT `support_tickets_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A saved run of the guidance test (assess.html): the answers, and the
-- ranked majors NextStep's matching produced, as JSON. `results` keeps each
-- major's name too, so a saved result still reads right if the major is
-- later renamed or deleted.
CREATE TABLE IF NOT EXISTS `assessments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `answers` text NOT NULL,
  `results` text NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `assessments_user_id_foreign` (`user_id`),
  CONSTRAINT `assessments_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A village around a city, for the transport estimate. The fare from the
-- village to its city is `custom_price` when set, otherwise the price of its
-- `distance` level (config/nextstep.php, transport.village_prices).
CREATE TABLE IF NOT EXISTS `villages` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `city_id` bigint unsigned NOT NULL,
  `name` varchar(255) NOT NULL,
  `distance` enum('close','medium','far') NOT NULL,
  `custom_price` decimal(6,2) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `villages_city_id_name_unique` (`city_id`,`name`),
  CONSTRAINT `villages_city_id_foreign` FOREIGN KEY (`city_id`) REFERENCES `cities` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One-way fare between two cities, the same in both directions. A pair is
-- stored once, with the smaller city id in `city_a_id`.
CREATE TABLE IF NOT EXISTS `city_routes` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `city_a_id` bigint unsigned NOT NULL,
  `city_b_id` bigint unsigned NOT NULL,
  `price` decimal(6,2) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `city_routes_pair_unique` (`city_a_id`,`city_b_id`),
  KEY `city_routes_city_b_id_foreign` (`city_b_id`),
  CONSTRAINT `city_routes_city_a_id_foreign` FOREIGN KEY (`city_a_id`) REFERENCES `cities` (`id`) ON DELETE CASCADE,
  CONSTRAINT `city_routes_city_b_id_foreign` FOREIGN KEY (`city_b_id`) REFERENCES `cities` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A student's feedback on the site: 1-5 stars and a short text, one per
-- student (sending again updates it). It shows on the home page right away,
-- best-rated first, with the student's first name only; an admin can hide it.
CREATE TABLE IF NOT EXISTS `feedback` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `rating` tinyint unsigned NOT NULL,
  `message` text NOT NULL,
  `is_hidden` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `feedback_user_id_unique` (`user_id`),
  KEY `feedback_rating_index` (`rating`),
  CONSTRAINT `feedback_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- How many chat-assistant messages each student sent on each day (UTC), for
-- the daily limit in config/chat.php. The conversations themselves aren't stored.
CREATE TABLE IF NOT EXISTS `chat_usage` (
  `user_id` bigint unsigned NOT NULL,
  `day` date NOT NULL,
  `messages` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`user_id`,`day`),
  CONSTRAINT `chat_usage_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

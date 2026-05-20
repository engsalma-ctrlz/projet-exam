SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE DATABASE IF NOT EXISTS eventhub_db
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE eventhub_db;

DROP TABLE IF EXISTS mail_logs;
DROP TABLE IF EXISTS registrations;
DROP TABLE IF EXISTS events;
DROP TABLE IF EXISTS categories;
DROP TABLE IF EXISTS users;

CREATE TABLE users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    email VARCHAR(255) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role ENUM('organizer', 'participant') NOT NULL DEFAULT 'participant',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE categories (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug VARCHAR(50) NOT NULL UNIQUE,
    label VARCHAR(100) NOT NULL,
    color_primary VARCHAR(7) NOT NULL DEFAULT '#2563EB',
    color_light VARCHAR(7) NOT NULL DEFAULT '#DBEAFE'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE events (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    description TEXT NOT NULL,
    event_date DATETIME NOT NULL,
    location VARCHAR(255) NOT NULL,
    capacity SMALLINT UNSIGNED NOT NULL,
    category VARCHAR(50) NOT NULL,
    organizer_email VARCHAR(255) NOT NULL,
    organizer_id INT UNSIGNED NULL,
    alert_sent TINYINT(1) NOT NULL DEFAULT 0,
    full_alert_sent TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT chk_events_capacity CHECK (capacity > 0),
    CONSTRAINT fk_events_organizer FOREIGN KEY (organizer_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_events_category FOREIGN KEY (category) REFERENCES categories(slug) ON UPDATE CASCADE,
    INDEX idx_events_date_category (event_date, category),
    INDEX idx_events_category_date (category, event_date),
    INDEX idx_events_organizer (organizer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE registrations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    event_id INT UNSIGNED NOT NULL,
    name VARCHAR(150) NOT NULL,
    email VARCHAR(255) NOT NULL,
    token VARCHAR(64) NOT NULL UNIQUE,
    registered_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_registrations_event FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
    UNIQUE KEY uq_registration_event_email (event_id, email),
    INDEX idx_registrations_event_date (event_id, registered_at),
    INDEX idx_registrations_registered_at (registered_at),
    INDEX idx_registrations_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE mail_logs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    type ENUM('confirmation', 'capacity_alert', 'ticket', 'other') NOT NULL,
    recipient VARCHAR(255) NOT NULL,
    event_id INT UNSIGNED NULL,
    error_message TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_mail_logs_event FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE SET NULL,
    INDEX idx_mail_logs_type_event (type, event_id),
    INDEX idx_mail_logs_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO categories (slug, label, color_primary, color_light) VALUES
('tech', 'Tech', '#2563EB', '#DBEAFE'),
('design', 'Design', '#7C3AED', '#EDE9FE'),
('business', 'Business', '#EA580C', '#FEF3C7'),
('science', 'Science', '#16A34A', '#DCFCE7');

INSERT INTO users (name, email, password, role) VALUES
('Organisateur ENSA', 'orga@ensa.ma', '$2y$12$aZEvOSr6uLZM6.ra6EeaeOAC.BDVBGjixrtViBigY3ZI8DXwjtusa', 'organizer'),
('Yassine El Fassi', 'yassine@example.ma', '$2y$12$aZEvOSr6uLZM6.ra6EeaeOAC.BDVBGjixrtViBigY3ZI8DXwjtusa', 'participant'),
('Salma Benali', 'salma@example.ma', '$2y$12$aZEvOSr6uLZM6.ra6EeaeOAC.BDVBGjixrtViBigY3ZI8DXwjtusa', 'participant'),
('Mehdi Khalil', 'mehdi@example.ma', '$2y$12$aZEvOSr6uLZM6.ra6EeaeOAC.BDVBGjixrtViBigY3ZI8DXwjtusa', 'participant'),
('Zineb Moussaoui', 'zineb@example.ma', '$2y$12$aZEvOSr6uLZM6.ra6EeaeOAC.BDVBGjixrtViBigY3ZI8DXwjtusa', 'participant');

INSERT INTO events (title, description, event_date, location, capacity, category, organizer_email, organizer_id, alert_sent, full_alert_sent) VALUES
('DevFest Marrakech 2026', 'La grande conference tech de Marrakech. Talks, ateliers pratiques et networking avec les professionnels du secteur.', '2026-09-20 09:00:00', 'ENSA Marrakech - Grand Amphi', 200, 'tech', 'orga@ensa.ma', 1, 0, 0),
('UX Design Workshop', 'Atelier intensif de design UX : prototypage Figma, tests utilisateurs, design systems. Places tres limitees.', '2026-07-28 14:00:00', 'Ecole Nationale des Arts, Marrakech', 30, 'design', 'orga@ensa.ma', 1, 1, 0),
('PHP & MVC Day', 'Journee dediee a PHP, architecture MVC native, bonnes pratiques PDO et securite des applications web.', '2026-11-08 09:30:00', 'ENSA Marrakech - Salle TP Informatique', 5, 'tech', 'orga@ensa.ma', 1, 0, 0),
('Startup Weekend Marrakech', '54h pour lancer votre startup. Mentors, jury, pitchs et reseautage.', '2026-08-30 18:00:00', 'Universite Cadi Ayyad', 60, 'business', 'orga@ensa.ma', 1, 0, 0),
('Conference IA et Medecine', 'Comment l IA transforme le diagnostic medical au Maroc.', '2026-10-10 10:00:00', 'Hopital Ibn Tofail, Marrakech', 120, 'science', 'orga@ensa.ma', 1, 0, 0);

INSERT INTO registrations (event_id, name, email, token, registered_at) VALUES
(1, 'Yassine El Fassi', 'yassine@example.ma', '1111111111111111111111111111111111111111111111111111111111111111', NOW() - INTERVAL 6 DAY),
(1, 'Salma Benali', 'salma@example.ma', '2222222222222222222222222222222222222222222222222222222222222222', NOW() - INTERVAL 2 DAY),
(2, 'Mehdi Khalil', 'mehdi@example.ma', '3333333333333333333333333333333333333333333333333333333333333333', NOW() - INTERVAL 1 DAY),
(2, 'Zineb Moussaoui', 'zineb@example.ma', '4444444444444444444444444444444444444444444444444444444444444444', NOW() - INTERVAL 12 HOUR),
(2, 'Nadia Alaoui', 'nadia@example.ma', '5555555555555555555555555555555555555555555555555555555555555555', NOW() - INTERVAL 8 HOUR),
(3, 'Omar Rami', 'omar@example.ma', '6666666666666666666666666666666666666666666666666666666666666666', NOW() - INTERVAL 3 HOUR),
(3, 'Imane Amrani', 'imane@example.ma', '7777777777777777777777777777777777777777777777777777777777777777', NOW() - INTERVAL 1 HOUR);

SET FOREIGN_KEY_CHECKS = 1;

-- L'index idx_events_date_category accelere searchEvents() quand les filtres de date
-- et de categorie sont combines, car MySQL peut parcourir directement la plage utile.

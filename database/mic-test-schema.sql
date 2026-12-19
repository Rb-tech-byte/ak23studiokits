-- Mic Test Lab Database Schema
-- AK23 Studio Kits

-- =====================================================
-- TABLE: mic_tests (Main microphones table)
-- =====================================================

CREATE TABLE IF NOT EXISTS mic_tests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    slug VARCHAR(255) NOT NULL UNIQUE,
    brand VARCHAR(100) NOT NULL,
    mic_type VARCHAR(50) NOT NULL,
    price DECIMAL(10, 2) DEFAULT 0.00,
    short_description TEXT,
    full_description TEXT,
    frequency_response VARCHAR(100),
    polar_pattern VARCHAR(100),
    connectivity VARCHAR(100),
    impedance VARCHAR(50),
    external_url VARCHAR(500),
    thumbnail VARCHAR(500),
    featured TINYINT(1) DEFAULT 0,
    status VARCHAR(20) DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_slug (slug),
    INDEX idx_brand (brand),
    INDEX idx_type (mic_type),
    INDEX idx_featured (featured),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- TABLE: mic_test_media (Gallery images)
-- =====================================================

CREATE TABLE IF NOT EXISTS mic_test_media (
    id INT AUTO_INCREMENT PRIMARY KEY,
    mic_id INT NOT NULL,
    media_type VARCHAR(20) NOT NULL,
    file_path VARCHAR(500) NOT NULL,
    label VARCHAR(100),
    sort_order INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (mic_id) REFERENCES mic_tests(id) ON DELETE CASCADE,
    INDEX idx_mic_id (mic_id),
    INDEX idx_media_type (media_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- TABLE: mic_audio_tests (Audio test recordings)
-- =====================================================

CREATE TABLE IF NOT EXISTS mic_audio_tests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    mic_id INT NOT NULL,
    test_type VARCHAR(50) NOT NULL,
    audio_file VARCHAR(500) NOT NULL,
    waveform_json TEXT,
    duration DECIMAL(6, 2) DEFAULT 0.00,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (mic_id) REFERENCES mic_tests(id) ON DELETE CASCADE,
    INDEX idx_mic_id (mic_id),
    INDEX idx_test_type (test_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- TABLE: mic_brands (Brand definitions)
-- =====================================================

CREATE TABLE IF NOT EXISTS mic_brands (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL UNIQUE,
    slug VARCHAR(100) NOT NULL UNIQUE,
    logo VARCHAR(500),
    website VARCHAR(500),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- TABLE: mic_types (Microphone types)
-- =====================================================

CREATE TABLE IF NOT EXISTS mic_types (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(50) NOT NULL UNIQUE,
    slug VARCHAR(50) NOT NULL UNIQUE,
    description TEXT,
    icon VARCHAR(100),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

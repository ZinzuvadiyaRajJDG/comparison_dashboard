-- Cannabis Competitive Analysis Platform
-- Database Schema

CREATE DATABASE IF NOT EXISTS cannabis_platform CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE cannabis_platform;

-- Users table (admin + clients)
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    full_name VARCHAR(150) NOT NULL,
    email VARCHAR(150),
    role ENUM('admin', 'client') NOT NULL DEFAULT 'client',
    is_active TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Clients table
CREATE TABLE clients (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    name VARCHAR(150) NOT NULL,
    slug VARCHAR(150) NOT NULL UNIQUE,
    website VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Competitors table (linked to clients)
CREATE TABLE competitors (
    id INT AUTO_INCREMENT PRIMARY KEY,
    client_id INT NOT NULL,
    name VARCHAR(150) NOT NULL,
    slug VARCHAR(150) NOT NULL,
    website VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE,
    UNIQUE KEY unique_client_competitor (client_id, slug)
);

-- Uploads table (each XLSX upload session)
CREATE TABLE uploads (
    id INT AUTO_INCREMENT PRIMARY KEY,
    client_id INT NOT NULL,
    competitor_id INT NOT NULL,
    uploaded_by INT NOT NULL,
    filename VARCHAR(255) NOT NULL,
    original_filename VARCHAR(255) NOT NULL,
    file_size INT,
    upload_date DATE NOT NULL,
    notes TEXT,
    status ENUM('processing', 'done', 'error') DEFAULT 'processing',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE,
    FOREIGN KEY (competitor_id) REFERENCES competitors(id) ON DELETE CASCADE,
    FOREIGN KEY (uploaded_by) REFERENCES users(id)
);

-- Products table (parsed rows from each sheet)
CREATE TABLE products (
    id INT AUTO_INCREMENT PRIMARY KEY,
    upload_id INT NOT NULL,
    sheet_name VARCHAR(100) NOT NULL,
    product_url TEXT,
    image_url TEXT,
    name VARCHAR(255),
    brand VARCHAR(255),
    strain_type VARCHAR(100),
    thc VARCHAR(50),
    terpenes VARCHAR(50),
    cbd VARCHAR(50),
    price DECIMAL(10,2),
    original_price DECIMAL(10,2),
    discount VARCHAR(50),
    badge VARCHAR(255),
    special_offer TEXT,
    row_order INT DEFAULT 0,
    FOREIGN KEY (upload_id) REFERENCES uploads(id) ON DELETE CASCADE,
    INDEX idx_upload_sheet (upload_id, sheet_name),
    INDEX idx_sheet (sheet_name)
);

-- Seed admin user (password: admin123)
INSERT INTO users (username, password, full_name, email, role) VALUES
('admin', '$2y$10$UWOj.LMGY5Zf4qSGAb1bg.T4V2I0kvrPSy0Qawr8uG.YkKOolec2W', 'Super Admin', 'admin@platform.com', 'admin');

-- Seed sample client users (password: client123)
INSERT INTO users (username, password, full_name, email, role) VALUES
('gynsyng', '$2y$10$MoQ5hzjwm7sKKIEAqRcqFOZ4Cgg6w7lxaooLp9Uss8H.xdKX0BEjC', 'Gynsyng Dispensary', 'info@gynsyng.com', 'client'),
('root22', '$2y$10$MoQ5hzjwm7sKKIEAqRcqFOZ4Cgg6w7lxaooLp9Uss8H.xdKX0BEjC', 'Root22 Dispensary', 'info@root22.com', 'client');

-- Seed clients
INSERT INTO clients (user_id, name, slug, website) VALUES
(2, 'Gynsyng', 'gynsyng', 'https://www.gynsyng.com'),
(3, 'Root22', 'root22', 'https://www.root22.com');

-- Seed competitors
INSERT INTO competitors (client_id, name, slug, website) VALUES
(1, 'Gynsyng', 'gynsyng', 'https://www.gynsyng.com'),
(1, 'Curaleaf', 'curaleaf', 'https://www.curaleaf.com'),
(1, 'Indigo', 'indigo', 'https://www.indigo.com'),
(1, 'Nirvana', 'nirvana', ''),
(2, 'Root22', 'root22', 'https://www.root22.com'),
(2, 'New Era', 'new-era', 'https://www.newera.com'),
(2, 'Valley Wellness', 'valley-wellness', 'https://www.valleywellness.com');

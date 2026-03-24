-- =============================================
-- SAMS - Student Accommodation Maintenance System
-- National Institute of Public Administration (NIPA)
-- Database Schema
-- =============================================

CREATE DATABASE IF NOT EXISTS sams_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE sams_db;

-- Users table (students, staff, admin)
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role ENUM('student','staff','admin') NOT NULL DEFAULT 'student',
    phone VARCHAR(20),
    room_number VARCHAR(20),
    department VARCHAR(100),
    status ENUM('active','inactive') DEFAULT 'active',
    profile_image VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Maintenance tickets
CREATE TABLE tickets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    student_id INT NOT NULL,
    title VARCHAR(200) NOT NULL,
    category ENUM('plumbing','electrical','carpentry','cleaning','internet','hvac','other') NOT NULL,
    priority ENUM('low','medium','high','emergency') DEFAULT 'medium',
    description TEXT NOT NULL,
    location VARCHAR(200),
    status ENUM('open','assigned','in_progress','on_hold','resolved','closed','cancelled') DEFAULT 'open',
    notes TEXT,
    before_image VARCHAR(255),
    after_image VARCHAR(255),
    time_started DATETIME,
    time_completed DATETIME,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Ticket assignments (staff assigned to tickets)
CREATE TABLE ticket_assignments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ticket_id INT NOT NULL,
    staff_id INT NOT NULL,
    assigned_by INT NOT NULL,
    assigned_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    notes TEXT,
    FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
    FOREIGN KEY (staff_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (assigned_by) REFERENCES users(id)
);

-- Ticket status history / activity log
CREATE TABLE ticket_history (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ticket_id INT NOT NULL,
    user_id INT NOT NULL,
    old_status VARCHAR(50),
    new_status VARCHAR(50),
    note TEXT,
    is_public TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id)
);

-- Inventory items
CREATE TABLE inventory (
    id INT AUTO_INCREMENT PRIMARY KEY,
    item_name VARCHAR(200) NOT NULL,
    category VARCHAR(100),
    description TEXT,
    quantity INT DEFAULT 0,
    unit VARCHAR(50) DEFAULT 'pcs',
    reorder_level INT DEFAULT 5,
    location VARCHAR(100),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Inventory requests by staff
CREATE TABLE inventory_requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    staff_id INT NOT NULL,
    ticket_id INT,
    item_id INT NOT NULL,
    quantity INT NOT NULL,
    reason TEXT,
    status ENUM('pending','approved','rejected','fulfilled') DEFAULT 'pending',
    reviewed_by INT,
    reviewed_at DATETIME,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (staff_id) REFERENCES users(id),
    FOREIGN KEY (ticket_id) REFERENCES tickets(id),
    FOREIGN KEY (item_id) REFERENCES inventory(id),
    FOREIGN KEY (reviewed_by) REFERENCES users(id)
);

-- Feedback / ratings
CREATE TABLE feedback (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ticket_id INT NOT NULL UNIQUE,
    student_id INT NOT NULL,
    rating INT CHECK (rating BETWEEN 1 AND 5),
    comment TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (ticket_id) REFERENCES tickets(id),
    FOREIGN KEY (student_id) REFERENCES users(id)
);

-- SLA tracking
CREATE TABLE sla_tracking (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ticket_id INT NOT NULL UNIQUE,
    deadline DATETIME NOT NULL,
    sla_hours INT DEFAULT 24,
    status ENUM('on_track','at_risk','breached') DEFAULT 'on_track',
    breached_at DATETIME,
    FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE
);

-- Audit logs
CREATE TABLE audit_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    action VARCHAR(255) NOT NULL,
    module VARCHAR(100),
    details TEXT,
    ip_address VARCHAR(45),
    timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);

-- System announcements
CREATE TABLE announcements (
    id INT AUTO_INCREMENT PRIMARY KEY,
    admin_id INT NOT NULL,
    title VARCHAR(255) NOT NULL,
    message TEXT NOT NULL,
    target_role ENUM('all','student','staff') DEFAULT 'all',
    is_active TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (admin_id) REFERENCES users(id)
);

-- =============================================
-- SEED DATA
-- =============================================

-- Default admin account (password: Admin@123)
INSERT INTO users (name, email, password, role, department) VALUES
('System Admin', 'admin@nipa.ac.zm', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin', 'IT Department'),
('John Mwale', 'staff@nipa.ac.zm', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'staff', 'Maintenance'),
('Mary Banda', 'student@nipa.ac.zm', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'student', NULL);

-- NOTE: All default passwords are "password" (hashed above is Laravel's default for testing)
-- Run this after setup to reset to proper passwords:
-- UPDATE users SET password = '$2y$10$...' WHERE ...
-- Or use the register/change password form

-- Sample inventory
INSERT INTO inventory (item_name, category, quantity, reorder_level, unit) VALUES
('Light Bulb (60W)', 'Electrical', 50, 10, 'pcs'),
('PVC Pipe (1/2 inch)', 'Plumbing', 20, 5, 'meters'),
('Paint Brush (2 inch)', 'General', 15, 5, 'pcs'),
('Cement Bag', 'Construction', 10, 3, 'bags'),
('Electrical Wire (2.5mm)', 'Electrical', 100, 20, 'meters'),
('Door Hinge', 'Carpentry', 30, 10, 'pcs'),
('Tap Washer', 'Plumbing', 40, 15, 'pcs'),
('Switch Socket', 'Electrical', 25, 5, 'pcs');


-- =============================================
-- PATCH: Changes added in v2 update
-- =============================================

-- Add rejection_reason to inventory_requests
ALTER TABLE inventory_requests
    ADD COLUMN IF NOT EXISTS rejection_reason VARCHAR(100) DEFAULT NULL AFTER status;

-- Add partially_resolved to tickets status enum
ALTER TABLE tickets
    MODIFY COLUMN status ENUM('open','assigned','in_progress','on_hold','partially_resolved','resolved','closed','cancelled') DEFAULT 'open';

-- New table: student work verifications (two-way confirmation)
CREATE TABLE IF NOT EXISTS ticket_verifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ticket_id INT NOT NULL UNIQUE,
    student_id INT NOT NULL,
    confirmed TINYINT(1) DEFAULT NULL COMMENT '1=confirmed done, 0=disputed',
    dispute_description TEXT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
    FOREIGN KEY (student_id) REFERENCES users(id)
);

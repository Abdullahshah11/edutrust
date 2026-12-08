-- ============================================================================
-- EduTrust PostgreSQL Database Schema & Seed Data
-- Course: Web Design & Development (5th Semester)
-- Compatible with PostgreSQL 13+
-- ============================================================================

DROP TABLE IF EXISTS verification_logs CASCADE;
DROP TABLE IF EXISTS reviews CASCADE;
DROP TABLE IF EXISTS inquiries CASCADE;
DROP TABLE IF EXISTS academy_documents CASCADE;
DROP TABLE IF EXISTS batches CASCADE;
DROP TABLE IF EXISTS teachers CASCADE;
DROP TABLE IF EXISTS fees CASCADE;
DROP TABLE IF EXISTS courses CASCADE;
DROP TABLE IF EXISTS academies CASCADE;
DROP TABLE IF EXISTS districts CASCADE;
DROP TABLE IF EXISTS users CASCADE;

CREATE TABLE users (
    id SERIAL PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    email VARCHAR(160) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role VARCHAR(20) NOT NULL DEFAULT 'student' CHECK (role IN ('admin', 'owner', 'student')),
    created_at TIMESTAMP WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE districts (
    id SERIAL PRIMARY KEY,
    name VARCHAR(100) NOT NULL UNIQUE
);

CREATE TABLE academies (
    id SERIAL PRIMARY KEY,
    owner_id INT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    name VARCHAR(180) NOT NULL,
    district_id INT NOT NULL REFERENCES districts(id) ON DELETE RESTRICT,
    address VARCHAR(255) NOT NULL,
    description TEXT NOT NULL,
    phone VARCHAR(30),
    email VARCHAR(160),
    status VARCHAR(20) NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'verified', 'rejected')),
    admin_note TEXT,
    created_at TIMESTAMP WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP,
    verified_at TIMESTAMP WITHOUT TIME ZONE NULL
);

CREATE TABLE courses (
    id SERIAL PRIMARY KEY,
    academy_id INT NOT NULL REFERENCES academies(id) ON DELETE CASCADE,
    name VARCHAR(150) NOT NULL,
    duration VARCHAR(80),
    fee NUMERIC(10, 2) CHECK (fee IS NULL OR fee >= 0),
    description TEXT
);

CREATE TABLE fees (
    id SERIAL PRIMARY KEY,
    academy_id INT NOT NULL REFERENCES academies(id) ON DELETE CASCADE,
    course_name VARCHAR(150) NOT NULL,
    amount NUMERIC(10, 2) NOT NULL CHECK (amount >= 0),
    notes VARCHAR(255)
);

CREATE TABLE teachers (
    id SERIAL PRIMARY KEY,
    academy_id INT NOT NULL REFERENCES academies(id) ON DELETE CASCADE,
    name VARCHAR(120) NOT NULL,
    qualification VARCHAR(180),
    subject VARCHAR(120),
    experience_years SMALLINT NOT NULL DEFAULT 0 CHECK (experience_years >= 0)
);

CREATE TABLE batches (
    id SERIAL PRIMARY KEY,
    academy_id INT NOT NULL REFERENCES academies(id) ON DELETE CASCADE,
    name VARCHAR(120) NOT NULL,
    start_date DATE,
    end_date DATE
);

CREATE TABLE academy_documents (
    id SERIAL PRIMARY KEY,
    academy_id INT NOT NULL REFERENCES academies(id) ON DELETE CASCADE,
    document_type VARCHAR(100) NOT NULL,
    file_path VARCHAR(255) NOT NULL,
    uploaded_at TIMESTAMP WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE inquiries (
    id SERIAL PRIMARY KEY,
    academy_id INT NOT NULL REFERENCES academies(id) ON DELETE CASCADE,
    user_id INT NULL REFERENCES users(id) ON DELETE SET NULL,
    sender_name VARCHAR(120),
    sender_email VARCHAR(160),
    message TEXT NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'new' CHECK (status IN ('new', 'answered', 'closed')),
    created_at TIMESTAMP WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE reviews (
    id SERIAL PRIMARY KEY,
    academy_id INT NOT NULL REFERENCES academies(id) ON DELETE CASCADE,
    user_id INT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    rating SMALLINT NOT NULL CHECK (rating BETWEEN 1 AND 5),
    comment TEXT,
    created_at TIMESTAMP WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT one_review_per_user UNIQUE (academy_id, user_id)
);

CREATE TABLE verification_logs (
    id SERIAL PRIMARY KEY,
    academy_id INT NOT NULL REFERENCES academies(id) ON DELETE CASCADE,
    admin_id INT NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    decision VARCHAR(20) NOT NULL CHECK (decision IN ('verified', 'rejected')),
    note TEXT,
    created_at TIMESTAMP WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Indexes for fast searching & filtering
CREATE INDEX idx_academies_status ON academies(status);
CREATE INDEX idx_academies_district ON academies(district_id);
CREATE INDEX idx_academies_owner ON academies(owner_id);
CREATE INDEX idx_courses_academy ON courses(academy_id);
CREATE INDEX idx_inquiries_academy ON inquiries(academy_id);
CREATE INDEX idx_reviews_academy ON reviews(academy_id);

-- Trigger to automatically set/clear verified_at when status changes
CREATE OR REPLACE FUNCTION fn_sync_academy_verified_at()
RETURNS TRIGGER AS $$
BEGIN
    IF NEW.status = 'verified' AND (OLD.status IS DISTINCT FROM 'verified' OR NEW.verified_at IS NULL) THEN
        NEW.verified_at := CURRENT_TIMESTAMP;
    ELSIF NEW.status <> 'verified' THEN
        NEW.verified_at := NULL;
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE TRIGGER trg_sync_academy_verified_at
BEFORE UPDATE ON academies
FOR EACH ROW
EXECUTE FUNCTION fn_sync_academy_verified_at();

-- Useful reporting view for live stats & dashboards
CREATE OR REPLACE VIEW vw_academy_overview AS
SELECT
    a.id,
    a.owner_id,
    a.name,
    a.district_id,
    d.name AS district_name,
    a.address,
    a.description,
    a.phone,
    a.email,
    a.status,
    a.admin_note,
    a.created_at,
    a.verified_at,
    u.name AS owner_name,
    u.email AS owner_email,
    COALESCE(ROUND(AVG(r.rating)::numeric, 1), 0) AS avg_rating,
    COUNT(DISTINCT r.id) AS total_reviews,
    COUNT(DISTINCT c.id) AS total_courses
FROM academies a
JOIN districts d ON d.id = a.district_id
JOIN users u ON u.id = a.owner_id
LEFT JOIN reviews r ON r.academy_id = a.id
LEFT JOIN courses c ON c.academy_id = a.id
GROUP BY a.id, d.name, u.name, u.email;

-- Seed Districts
INSERT INTO districts (name) VALUES
('Mardan'),
('Peshawar'),
('Swat'),
('Abbottabad'),
('Charsadda'),
('Nowshera'),
('Swabi'),
('Kohat'),
('Bannu'),
('Dera Ismail Khan'),
('Islamabad');

-- Seed Demo Users (password for all three demo accounts is: password)
INSERT INTO users (name, email, password, role) VALUES
('EduTrust Admin', 'admin@edutrust.test', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.', 'admin'),
('Demo Academy Owner', 'owner@edutrust.test', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.', 'owner'),
('Demo Student', 'student@edutrust.test', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.', 'student');

-- Seed Verified & Pending Academies
INSERT INTO academies (owner_id, name, district_id, address, description, phone, email, status, verified_at) VALUES
(2, 'Mardan Science Academy', 1, 'Main Malakand Road, Mardan', 'Coaching for MDCAT, ECAT, NET and FSc science subjects with experienced faculty and weekly tests.', '03001234567', 'info@mardanscience.test', 'verified', CURRENT_TIMESTAMP),
(2, 'Peshawar Digital & Coding Hub', 2, 'University Road, near Islamia College, Peshawar', 'Hands-on training in Web Design, Full Stack Development, Python, Databases, and Freelancing.', '03119876543', 'hello@peshawarcoding.test', 'verified', CURRENT_TIMESTAMP),
(2, 'Swat Scholars Coaching Center', 3, 'Fizagat Main Bazaar, Mingora, Swat', 'Quality tuition and entry test preparation for matric, intermediate, and university aspirants.', '03455544332', 'admissions@swatscholars.test', 'pending', NULL);

-- Seed Courses
INSERT INTO courses (academy_id, name, duration, fee, description) VALUES
(1, 'MDCAT Preparation', '6 Months', 25000.00, 'Complete medical entry test preparation with full-length practice exams.'),
(1, 'ECAT Preparation', '4 Months', 20000.00, 'Engineering entry test preparation covering Physics, Maths, Chemistry, and English.'),
(2, 'Web Design & Full Stack Bootcamp', '3 Months', 18000.00, 'HTML5, CSS3, Bootstrap, JavaScript, jQuery, PHP, and PostgreSQL practical training.'),
(2, 'Python & Data Analytics', '2.5 Months', 15000.00, 'Programming fundamentals, data manipulation, and SQL reporting.');

-- Seed Sample Reviews & Inquiries
INSERT INTO reviews (academy_id, user_id, rating, comment) VALUES
(1, 3, 5, 'Strong test series and supportive teachers in Mardan.'),
(2, 3, 4, 'Practical labs and helpful instructors for web development.');

INSERT INTO inquiries (academy_id, user_id, sender_name, sender_email, message, status) VALUES
(1, 3, 'Demo Student', 'student@edutrust.test', 'When is the next MDCAT batch starting and what is the installment policy?', 'new');

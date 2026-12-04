<?php
// This script must run without including db.php first, as it needs to create the database.
$host = '127.0.0.1'; $port = '3306'; $user = 'root'; $pass = ''; $db = 'fitness_db';
try {
    // Connect to MySQL server without specifying a DB
    $pdo_init = new PDO("mysql:host=$host;port=$port", $user, $pass);
    $pdo_init->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo_init->exec("CREATE DATABASE IF NOT EXISTS `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");

    // Now connect to the specific database
    // We can now safely include db.php as the database is guaranteed to exist.
    require_once 'db.php';
    // The $pdo object is now available from db.php

    // --- 1. Create All Tables ---
    $queries = [
        "CREATE TABLE IF NOT EXISTS users (
            user_id INT AUTO_INCREMENT PRIMARY KEY,
            cnic VARCHAR(50), admin_id VARCHAR(50), trainer_id VARCHAR(50), email VARCHAR(150),
            name VARCHAR(150), specialty VARCHAR(50),
            password_hash VARCHAR(255), role ENUM('member','admin','trainer'),
            account_status ENUM('active','suspended','banned','left') DEFAULT 'active', dues_cleared_until DATE NULL DEFAULT NULL,
            UNIQUE KEY uq_cnic (cnic), UNIQUE KEY uq_ad (admin_id), UNIQUE KEY uq_tr (trainer_id), UNIQUE KEY uq_email (email),
            INDEX idx_log (cnic, role, account_status)
        ) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS classes (
            class_id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(150), class_type VARCHAR(80), start_time TIME, class_date DATE,
            capacity INT DEFAULT 25, status ENUM('scheduled', 'completed', 'cancelled') NOT NULL DEFAULT 'scheduled', instructor_id INT NULL,
            FOREIGN KEY (instructor_id) REFERENCES users(user_id) ON DELETE SET NULL,
            INDEX idx_sched (class_date, start_time)
        ) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS bookings (
            booking_id INT AUTO_INCREMENT PRIMARY KEY,
            class_id INT, user_id INT, seats_booked INT, status ENUM('active','cancelled','refunded','ended') DEFAULT 'active', attendance_status ENUM('unmarked','present','absent') DEFAULT 'unmarked',
            booking_fee DECIMAL(10,2), penalty_fine DECIMAL(10,2) DEFAULT 0, refund_amount DECIMAL(10,2) DEFAULT 0,
            slip_path VARCHAR(255), pdf_slip_path VARCHAR(255),
            receipt_code VARCHAR(100) UNIQUE, booking_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (class_id) REFERENCES classes(class_id) ON DELETE RESTRICT,
            FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE RESTRICT,
            INDEX idx_cap (class_id, status)
        ) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS waitlists (
            waitlist_id INT AUTO_INCREMENT PRIMARY KEY,
            class_id INT, user_id INT, seats_requested INT, request_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (class_id) REFERENCES classes(class_id) ON DELETE CASCADE,
            FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
            INDEX idx_fifo (class_id, request_time)
        ) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS monthly_bill_items (
            item_id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT, booking_id INT, bill_id INT, type VARCHAR(20), amount DECIMAL(10,2), fee_desc VARCHAR(255),
            item_type ENUM('class_fee', 'penalty') NOT NULL DEFAULT 'class_fee', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE RESTRICT
        ) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS monthly_bills (
            bill_id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT, period_start DATE, period_end DATE, amount_due DECIMAL(10,2),
            status ENUM('generated','pending_verification','paid','rejected') DEFAULT 'generated',
            payment_screenshot_path VARCHAR(255), slip_filename VARCHAR(255),
            generated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE RESTRICT
        ) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS audit_logs (
            log_id INT AUTO_INCREMENT PRIMARY KEY, user_id INT, action_type VARCHAR(50), action_desc TEXT, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS interim_bills (
            id INT AUTO_INCREMENT PRIMARY KEY,
            bill_id VARCHAR(50) NOT NULL UNIQUE,
            user_id INT NOT NULL,
            total_amount DECIMAL(10, 2) NOT NULL DEFAULT 0, 
            status VARCHAR(50) NOT NULL DEFAULT 'generated',
            payment_screenshot_path VARCHAR(255),
            slip_filename VARCHAR(255),
            generated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
        ) ENGINE=InnoDB",
        "CREATE TABLE IF NOT EXISTS interim_bill_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            interim_bill_id VARCHAR(50) NOT NULL,
            booking_id INT NOT NULL,
            item_description VARCHAR(255) NOT NULL,
            amount DECIMAL(10, 2) NOT NULL, item_type ENUM('class_fee', 'penalty') NOT NULL DEFAULT 'class_fee',
            CONSTRAINT fk_interim_bill FOREIGN KEY (interim_bill_id) REFERENCES interim_bills(bill_id) ON DELETE CASCADE,
            CONSTRAINT fk_booking FOREIGN KEY (booking_id) REFERENCES bookings(booking_id) ON DELETE CASCADE
        ) ENGINE=InnoDB"
    ];

    // --- REMOVED: Create reviews table ---
    // The following query was removed to disable the rating feature.
    // "CREATE TABLE IF NOT EXISTS reviews (
    //     review_id INT AUTO_INCREMENT PRIMARY KEY, class_id INT NOT NULL, user_id INT NOT NULL, rating INT NOT NULL, comment TEXT, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    //     FOREIGN KEY (class_id) REFERENCES classes(class_id) ON DELETE CASCADE, FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    //     UNIQUE KEY unique_review (user_id, class_id)
    // )"

    foreach($queries as $q) {
        $pdo->exec($q);
    }

    // --- Schema Upgrade Logic ---
    // Check if the 'email' column exists in the 'users' table
    $check_col = $pdo->query("SHOW COLUMNS FROM `users` LIKE 'email'");
    if ($check_col->rowCount() == 0) {
        echo "<h3>Applying database upgrade: Adding 'email' column to users table...</h3>";
        $pdo->exec("ALTER TABLE `users` ADD COLUMN `email` VARCHAR(150) NULL AFTER `trainer_id`, ADD UNIQUE KEY `uq_email` (`email`)");
        echo "<h3>Upgrade complete.</h3>";
    }

    // Check if the 'status' column exists in the 'classes' table
    $check_class_status_col = $pdo->query("SHOW COLUMNS FROM `classes` LIKE 'status'");
    if ($check_class_status_col->rowCount() == 0) {
        echo "<h3>Applying database upgrade: Adding 'status' column to classes table...</h3>";
        $pdo->exec("ALTER TABLE `classes` ADD COLUMN `status` ENUM('scheduled', 'completed') NOT NULL DEFAULT 'scheduled' AFTER `capacity`");
        echo "<h3>Upgrade complete.</h3>";
    }

    // Check if the 'dues_cleared_until' column exists in the 'users' table
    $check_dues_col = $pdo->query("SHOW COLUMNS FROM `users` LIKE 'dues_cleared_until'");
    if ($check_dues_col->rowCount() == 0) {
        echo "<h3>Applying database upgrade: Adding 'dues_cleared_until' column to users table...</h3>";
        $pdo->exec("ALTER TABLE `users` ADD COLUMN `dues_cleared_until` DATE NULL DEFAULT NULL AFTER `account_status`");
        echo "<h3>Upgrade complete.</h3>";
    }

    // --- Integrated Migrations ---
    // Add attendance_status to bookings
    if ($pdo->query("SHOW COLUMNS FROM `bookings` LIKE 'attendance_status'")->rowCount() == 0) {
        $pdo->exec("ALTER TABLE bookings ADD COLUMN attendance_status ENUM('unmarked', 'present', 'absent') DEFAULT 'unmarked';");
    }
    // Add slip paths to bookings
    if ($pdo->query("SHOW COLUMNS FROM `bookings` LIKE 'slip_path'")->rowCount() == 0) {
        $pdo->exec("ALTER TABLE bookings ADD COLUMN slip_path VARCHAR(255);");
    }
    if ($pdo->query("SHOW COLUMNS FROM `bookings` LIKE 'pdf_slip_path'")->rowCount() == 0) {
        $pdo->exec("ALTER TABLE bookings ADD COLUMN pdf_slip_path VARCHAR(255);");
    }
    // Add slip_filename to monthly_bills
    if ($pdo->query("SHOW COLUMNS FROM `monthly_bills` LIKE 'slip_filename'")->rowCount() == 0) {
        $pdo->exec("ALTER TABLE monthly_bills ADD COLUMN slip_filename VARCHAR(255);");
    }
    // Add columns to interim_bills
    if ($pdo->query("SHOW COLUMNS FROM `interim_bills` LIKE 'status'")->rowCount() == 0) {
        $pdo->exec("ALTER TABLE interim_bills ADD COLUMN status VARCHAR(50) NOT NULL DEFAULT 'generated';");
    }
    if ($pdo->query("SHOW COLUMNS FROM `interim_bills` LIKE 'payment_screenshot_path'")->rowCount() == 0) {
        $pdo->exec("ALTER TABLE interim_bills ADD COLUMN payment_screenshot_path VARCHAR(255);");
    }
    // Add item_type to interim_bill_items
    if ($pdo->query("SHOW COLUMNS FROM `interim_bill_items` LIKE 'item_type'")->rowCount() == 0) {
        $pdo->exec("ALTER TABLE interim_bill_items ADD COLUMN item_type ENUM('class_fee', 'penalty') NOT NULL DEFAULT 'class_fee';");
    }
    // Add item_type to monthly_bill_items
    if ($pdo->query("SHOW COLUMNS FROM `monthly_bill_items` LIKE 'item_type'")->rowCount() == 0) {
        $pdo->exec("ALTER TABLE monthly_bill_items ADD COLUMN item_type ENUM('class_fee', 'penalty') NOT NULL DEFAULT 'class_fee';");
    }
    $pdo->exec("ALTER TABLE bookings MODIFY COLUMN status ENUM('active', 'cancelled', 'refunded', 'ended') DEFAULT 'active';");
    $pdo->exec("ALTER TABLE classes MODIFY COLUMN status ENUM('scheduled', 'completed', 'cancelled') NOT NULL DEFAULT 'scheduled';");
    $pdo->exec("ALTER TABLE users MODIFY COLUMN account_status ENUM('active','suspended','banned','left') DEFAULT 'active';");
    $pdo->exec("DROP TABLE IF EXISTS reviews;");
    if ($pdo->query("SHOW COLUMNS FROM `classes` LIKE 'rating_avg'")->rowCount() > 0) {
        $pdo->exec("ALTER TABLE classes DROP COLUMN rating_avg;");
    }

    // --- 3. Sync User Accounts to Match Config ---
    require_once 'config.php';
    $accounts = get_account_seed_data();

    // Prepare IDs from config.php
    $config_admin_ids = [];
    $config_trainer_ids = [];
    foreach ($accounts as $a) {
        if ($a['role'] === 'admin') {
            $config_admin_ids[] = $a['id'];
        } elseif ($a['role'] === 'trainer') {
            $config_trainer_ids[] = $a['id'];
        }
    }

    // Insert or update admins and trainers
    foreach ($accounts as $a) {
        $password_hash = password_hash($a['pass'], PASSWORD_BCRYPT);
        $specialty = $a['sp'] ?? null;

        if ($a['role'] === 'admin') {
            $sql = "INSERT INTO users (admin_id, name, password_hash, role) VALUES (?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE name = VALUES(name), password_hash = VALUES(password_hash), account_status = 'active'";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$a['id'], $a['name'], $password_hash, 'admin']);
        } elseif ($a['role'] === 'trainer') {
            $sql = "INSERT INTO users (trainer_id, name, specialty, password_hash, role) VALUES (?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE name = VALUES(name), specialty = VALUES(specialty), password_hash = VALUES(password_hash), account_status = 'active'";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$a['id'], $a['name'], $specialty, $password_hash, 'trainer']);
        }
    }

    // --- AGGRESSIVE CLEANUP: Delete any extra admins not in config.php ---
    if (!empty($config_admin_ids)) {
        $placeholders = implode(',', array_fill(0, count($config_admin_ids), '?'));
        $sql = "DELETE FROM users WHERE role = 'admin' AND admin_id NOT IN ($placeholders)";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($config_admin_ids);
    }

    // --- AGGRESSIVE CLEANUP: Delete any extra trainers not in config.php ---
    if (!empty($config_trainer_ids)) {
        $placeholders = implode(',', array_fill(0, count($config_trainer_ids), '?'));
        $sql = "DELETE FROM users WHERE role = 'trainer' AND trainer_id NOT IN ($placeholders)";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($config_trainer_ids);
    }

    // --- 4. Synchronize Classes ---
    // Load centralized class template
    require_once dirname(__DIR__) . '/db/cron_job.php';
    $class_template = get_class_template($pdo);

    // Get dates to synchronize classes for
    $dates_to_sync = [];
    for ($i = 0; $i < BOOKING_WINDOW_DAYS; $i++) {
        $dates_to_sync[] = date('Y-m-d', strtotime("+$i days"));
    }

    // For each date:
    foreach ($dates_to_sync as $date) {
        // Get existing classes for this date
        $existing_stmt = $pdo->prepare("SELECT * FROM classes WHERE class_date = ?");
        $existing_stmt->execute([$date]);
        $existing_classes = $existing_stmt->fetchAll(PDO::FETCH_ASSOC);

        // Delete classes on this date NOT in config.php template (compare title and start_time)
        foreach ($existing_classes as $existing_class) {
            $found = false;
            foreach ($class_template as $tpl_class) {
                $tpl_start_time = $tpl_class[2];
                $tpl_title = $tpl_class[0];
                if ($existing_class['title'] === $tpl_title && $existing_class['start_time'] === $tpl_start_time) {
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                $del_stmt = $pdo->prepare("DELETE FROM classes WHERE class_id = ?");
                $del_stmt->execute([$existing_class['class_id']]);
            }
        }

        // For each class in template, insert or update
        foreach ($class_template as $class) {
            $instructor_id = $class[4];
            if (!$instructor_id) {
                continue;
            }

            // Check if class already exists
            $check_stmt = $pdo->prepare("SELECT class_id FROM classes WHERE class_date = ? AND title = ? AND start_time = ?");
            $check_stmt->execute([$date, $class[0], $class[2]]);
            $class_id = $check_stmt->fetchColumn();

            if ($class_id) {
                // Update existing class (capacity, instructor_id, status)
                $update_stmt = $pdo->prepare("UPDATE classes SET capacity = ?, instructor_id = ?, status = 'scheduled', class_type = ? WHERE class_id = ?");
                $update_stmt->execute([$class[3], $instructor_id, $class[1], $class_id]);
            } else {
                // Insert new class
                $insert_stmt = $pdo->prepare("INSERT INTO classes (title, class_type, class_date, start_time, capacity, instructor_id, status) VALUES (?, ?, ?, ?, ?, ?, 'scheduled')");
                $insert_stmt->execute([$class[0], $class[1], $date, $class[2], $class[3], $instructor_id]);
            }
        }
    }

    echo "<h1>Database Installed & Optimized. Now you can start using the application.</h1>";
} catch(PDOException $e){
    error_log('Database setup failed: ' . $e->getMessage());
    die("Database Setup Failed. Check server logs for details.");
}
?>

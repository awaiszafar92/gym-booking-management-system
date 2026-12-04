<?php
/**
 * =================================================================
 * CRON JOB RUNNER
 * =================================================================
 * This script is intended to be executed on a schedule (e.g., daily)
 * by a cron job or a scheduled task on your server.
 *
 * It can be used for tasks like:
 * - Generating monthly bills for all active members.
 * - Deactivating expired memberships.
 * - Sending email reminders.
 */

if (!function_exists('generate_classes_for_day')) {
    /**
     * Generates classes for a specific day based on the master template in config.php.
     * It ensures that classes are not duplicated if they already exist.
     *
     * @param PDO $pdo The database connection object.
     * @param string $date The date to generate classes for, in 'Y-m-d' format.
     */
    function generate_classes_for_day($pdo, $date) {
        require_once __DIR__ . '/config.php';
        $class_template = get_class_template($pdo);

        foreach ($class_template as $class) {
            $instructor_id = $class[4];
            if (!$instructor_id) continue; // Skip if instructor can't be found

            // Check if this exact class already exists for this date
            $check_stmt = $pdo->prepare("SELECT class_id FROM classes WHERE class_date = ? AND title = ? AND start_time = ?");
            $check_stmt->execute([$date, $class[0], $class[2]]);

            if ($check_stmt->fetchColumn() === false) {
                $insert_stmt = $pdo->prepare("INSERT INTO classes (title, class_type, class_date, start_time, capacity, instructor_id, status) VALUES (?, ?, ?, ?, ?, ?, 'scheduled')");
                $insert_stmt->execute([$class[0], $class[1], $date, $class[2], $class[3], $instructor_id]);
            }
        }
    }
}
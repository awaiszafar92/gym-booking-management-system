<?php
// This file acts as a "cron job" to be triggered by user visits.

function generate_classes_for_day($pdo, $date_to_generate) {
    // CRITICAL FIX: Check if SCHEDULED classes already exist for this date.
    // This allows the system to regenerate a day's schedule if all classes for that day were cancelled (e.g., when a trainer was marked as "Left").
    $check_stmt = $pdo->prepare("SELECT COUNT(*) FROM classes WHERE class_date = ? AND status = 'scheduled'");
    $check_stmt->execute([$date_to_generate]);
    if ($check_stmt->fetchColumn() > 0) {
        return "Classes for $date_to_generate already exist. No action taken.";
    }

    // --- Use the Centralized Class Configuration ---
    require_once dirname(__DIR__) . '/db/config.php';
    $class_template = get_class_template($pdo);

    $insert_stmt = $pdo->prepare(
        "INSERT INTO classes (title, class_type, class_date, start_time, capacity, instructor_id, status) VALUES (?, ?, ?, ?, ?, ?, 'scheduled')"
    );

    $classes_generated = 0;
    foreach ($class_template as $class) {
        $instructor_id = $class[4]; // Get instructor ID from the template
        // Only create the class if the specified trainer was found in the database
        if (!$instructor_id) {
            continue; // Skip this class if the trainer isn't found
        }

        $insert_stmt->execute([
            $class[0],          // Title
            $class[1],          // Class Type
            $date_to_generate,  // Class Date
            $class[2],          // Start Time
            $class[3],          // Capacity
            $instructor_id      // Instructor ID
        ]);
        $classes_generated++;
    }

    return "Successfully generated $classes_generated classes for $date_to_generate.";
}
?>
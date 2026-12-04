<?php
/**
 * =================================================================
 * MASTER CONFIGURATION BLUEPRINT
 * =================================================================
 * This is the single source of truth for default accounts and classes.
 * The setup script and other system parts use this file as a reference.
 * To change a default user, class, or trainer assignment, edit it here.
 */

// --- 1. MASTER CLASS SCHEDULE TEMPLATE ---
function get_class_template($pdo) {
    // This helper function gets a trainer's ID from their unique trainer_id string.
    $get_id = function($trainer_id_str) use ($pdo) {
        $stmt = $pdo->prepare("SELECT user_id FROM users WHERE trainer_id = ? AND account_status = 'active'");
        $stmt->execute([$trainer_id_str]);
        return $stmt->fetchColumn();
    };

    return [
        // Title, Type, Start Time, Capacity, Correct Instructor ID
        ['Morning Yoga',          'YOGA',          '08:00:00', 15, $get_id('BSEF24M511')], // M Ans
        ['Pro Body Building',     'BODY BUILDING', '10:00:00', 10, $get_id('BSEF24M531')], // M Zaed
        ['Advanced Calisthenics', 'CALISTHENICS',  '12:00:00', 12, $get_id('BSEF24M523')], // M Aoun
        ['Night Yoga',            'YOGA',          '18:00:00', 15, $get_id('BSEF24M511')], // M Ans
        ['Evening Body Building', 'BODY BUILDING', '20:00:00', 10, $get_id('BSEF24M531')], // M Zaed
        ['Night Calisthenics',    'CALISTHENICS',  '22:00:00', 12, $get_id('BSEF24M523')], // M Aoun
    ];
}

// --- 2. MASTER DEFAULT USER ACCOUNTS ---
function get_account_seed_data() {
    return [
        // Admins
        ['id'=>'BSEF24M529', 'pass'=>'JILLANI2806', 'role'=>'admin', 'name'=>'Arslan Ahmad'],
        ['id'=>'BSEF24M521', 'pass'=>'MALIK521', 'role'=>'admin', 'name'=>'M Ahmad'],
        ['id'=>'BSEF24M555', 'pass'=>'HANNO555', 'role'=>'admin', 'name'=>'Awais Zafar'],
        ['id'=>'BSEF24M507', 'pass'=>'QASIM507', 'role'=>'admin', 'name'=>'M Qasim'],
        
        // Trainers
        ['id'=>'BSEF24M511', 'pass'=>'ANS4518', 'role'=>'trainer', 'name'=>'M Ans', 'sp'=>'Yoga'],
        ['id'=>'BSEF24M531', 'pass'=>'ZAEDBH3', 'role'=>'trainer', 'name'=>'M Zaed', 'sp'=>'Body Building'],
        ['id'=>'BSEF24M523', 'pass'=>'AOUN523', 'role'=>'trainer', 'name'=>'M Aoun', 'sp'=>'Calisthenics']
    ];
}

// --- 3. MASTER CLASS PRICES ---
function get_class_prices() {
    return [
        'YOGA' => 3000,
        'BODY BUILDING' => 4000,
        'CALISTHENICS' => 3500,
        'DEFAULT' => 2000 // Fallback price for any unlisted class type
    ];
}

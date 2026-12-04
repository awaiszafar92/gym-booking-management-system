<?php
require_once '../db/db.php';
require_once '../db/auth_functions.php';
require_once '../db/auth_functions.php';
require_once '../db/message_helper.php';

enforce_secure_page();

// --- SECURITY: Ensure only admins can access this page ---
if (check_login('admin') !== true) {
    set_message('error', 'You are not authorized to access this page.');
    header("Location: member_login.php");
    exit;
}

// --- CONFIGURATION: Define the root directory for the file manager ---
// realpath() resolves any '..' and ensures we have a canonical path.
define('FILE_MANAGER_ROOT', realpath(dirname(__DIR__) . '/uploads'));

// --- HELPER FUNCTION: Format file size for readability ---
function format_file_size($bytes) {
    if ($bytes >= 1073741824) {
        return number_format($bytes / 1073741824, 2) . ' GB';
    } elseif ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2) . ' MB';
    } elseif ($bytes >= 1024) {
        return number_format($bytes / 1024, 2) . ' KB';
    } elseif ($bytes > 0) {
        return $bytes . ' bytes';
    } else { return '0 bytes'; }
}

// --- SEARCH LOGIC ---
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['search'])) {
    $search_term = trim($_GET['search']);
    $found_path = null;

    if (!empty($search_term)) {
        // 1. Search by CNIC (assumes CNIC is used as folder name)
        $potential_cnic_path = FILE_MANAGER_ROOT . '/' . $search_term;
        if (is_dir($potential_cnic_path)) {
            $found_path = $search_term;
        }

        // 2. If not found as a CNIC folder, search by ID in database
        if (!$found_path) {
            $slip_path = null;
            
            if (is_numeric($search_term)) { // Could be a booking_id or monthly_bill_id
                // Check bookings table
                $stmt = $pdo->prepare("SELECT slip_path FROM bookings WHERE booking_id = ?");
                $stmt->execute([$search_term]);
                $slip_path = $stmt->fetchColumn();

                // Check monthly_bills table if not found in bookings
                if (!$slip_path) {
                    $stmt = $pdo->prepare("SELECT mb.slip_filename, u.cnic FROM monthly_bills mb JOIN users u ON mb.user_id = u.user_id WHERE mb.bill_id = ?");
                    $stmt->execute([$search_term]);
                    $result = $stmt->fetch();
                    if ($result && $result['slip_filename']) {
                        $slip_path = "uploads/{$result['cnic']}/monthly_slips/{$result['slip_filename']}";
                    }
                }
            } elseif (strpos($search_term, 'INTERIM-') === 0) { // Check interim_bills table
                $stmt = $pdo->prepare("SELECT ib.slip_filename, u.cnic FROM interim_bills ib JOIN users u ON ib.user_id = u.user_id WHERE ib.bill_id = ?");
                $stmt->execute([$search_term]);
                $result = $stmt->fetch();
                if ($result && $result['slip_filename']) {
                    $slip_path = "uploads/{$result['cnic']}/interim_slips/{$result['slip_filename']}";
                }
            }

            if ($slip_path) {
                // We have a path like 'uploads/12345/slips/file.html'. We need the part after 'uploads/'.
                $relative_slip_path = str_replace('\\', '/', $slip_path);
                if (strpos($relative_slip_path, 'uploads/') !== false) {
                    $relative_slip_path = substr($relative_slip_path, strpos($relative_slip_path, 'uploads/') + strlen('uploads/'));
                }
                // We want the directory, not the file itself.
                $found_path = dirname($relative_slip_path);
            }
        }

        if ($found_path) {
            set_message('success', 'Found match for "' . htmlspecialchars($search_term) . '".');
            header('Location: admin_file_manager.php?path=' . urlencode($found_path));
            exit;
        } else {
            set_message('error', 'No file or folder found for "' . htmlspecialchars($search_term) . '".');
            // Redirect back to the file manager root to show the message
            header('Location: admin_file_manager.php');
            exit;
        }
    }
}


// --- ACTION HANDLING: View or Download a file ---
$action = $_GET['action'] ?? null;
$file_path_param = $_GET['file'] ?? null;

if ($action && $file_path_param) {
    $file_path = realpath(FILE_MANAGER_ROOT . '/' . $file_path_param);

    // --- SECURITY: Prevent directory traversal attacks ---
    // Ensure the requested file path is within the defined root directory.
    if (!$file_path || strpos($file_path, FILE_MANAGER_ROOT) !== 0 || !is_file($file_path)) {
        // Use a more graceful error message instead of die()
        set_message('error', 'File not found or access denied.');
        header('Location: admin_file_manager.php?path=' . urlencode(dirname($file_path_param)));
        exit;
    }

    if ($action === 'download') {
        header('Content-Description: File Transfer');
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . basename($file_path) . '"');
        header('Expires: 0');
        header('Cache-Control: must-revalidate');
        header('Pragma: public');
        header('Content-Length: ' . filesize($file_path));
        readfile($file_path);
        exit;
    }

    if ($action === 'view') {
        // --- NEW: Differentiate between file types for viewing ---
        $file_extension = strtolower(pathinfo($file_path, PATHINFO_EXTENSION));

        if ($file_extension === 'html') {
            // If it's an HTML file, render it directly as a webpage.
            header('Content-Type: text/html');
            readfile($file_path);
            exit;
        }
        // For other file types (php, css, js, etc.), the logic to display the code
        // is handled below within the standard page layout.
    }
}


// --- DIRECTORY NAVIGATION LOGIC ---
$current_path_param = $_GET['path'] ?? '';
$current_path = realpath(FILE_MANAGER_ROOT . '/' . $current_path_param);

// --- SECURITY: Validate the current path ---
if (!$current_path || strpos($current_path, FILE_MANAGER_ROOT) !== 0 || !is_dir($current_path)) {
    // If path is invalid, redirect to the root of the file manager.
    set_message('error', 'Invalid directory specified. Resetting to root.');
    header('Location: admin_file_manager.php');
    exit;
}

// Get the relative path for display and links
$relative_path = substr($current_path, strlen(FILE_MANAGER_ROOT));
$relative_path = ltrim(str_replace('\\', '/', $relative_path), '/');

// --- BREADCRUMB LOGIC ---
$path_parts = explode('/', trim($relative_path, '/'));
$breadcrumbs = [];
$current_breadcrumb_path = '';
if (!empty($relative_path)) {
    foreach ($path_parts as $part) {
        $current_breadcrumb_path .= ($current_breadcrumb_path ? '/' : '') . $part;
        $breadcrumbs[] = ['name' => $part, 'path' => $current_breadcrumb_path];
    }
}

$items = scandir($current_path);
$directories = [];
$files = [];

foreach ($items as $item) {
    if ($item === '.' || $item === '..') continue;

    $full_item_path = $current_path . DIRECTORY_SEPARATOR . $item;
    if (is_dir($full_item_path)) {
        $directories[] = $item;
    } else {
        $files[] = $item;
    }
}

require_once '../includes/header.php';
?>

<div class="container" style="margin-top: 2rem;">
    <h2 class="form-branding">File Manager</h2>
    
    <!-- Search Form -->
    <div class="search-bar" style="margin-bottom: 1rem;">
        <form method="GET" action="admin_file_manager.php" style="display: flex; gap: 10px;">
            <input type="text" name="search" placeholder="Search by CNIC, Bill ID, or Booking ID..." style="flex-grow: 1; padding: 10px;" required>
            <button type="submit" class="btn">Search</button>
        </form>
    </div>

    <?php display_message(); ?>

    <!-- Breadcrumbs -->
    <div class="breadcrumbs" style="padding: 10px 15px; background-color: #f0f0f0; border-radius: 5px; margin-bottom: 1rem; font-family: monospace;">
        <a href="?path=">Root</a> &gt;
        <?php foreach ($breadcrumbs as $crumb): ?>
            <a href="?path=<?php echo urlencode($crumb['path']); ?>"><?php echo htmlspecialchars($crumb['name']); ?></a> &gt;
        <?php endforeach; ?>
    </div>

    <?php if ($action === 'view' && $file_path): ?>
        <div class="file-view-container" style="margin-bottom: 2rem;">
            <h3>Viewing: <?php echo htmlspecialchars(basename($file_path)); ?></h3>
            <a href="?path=<?php echo urlencode(dirname($file_path_param)); ?>" class="btn btn-secondary" style="margin-bottom: 1rem;">&larr; Back to File List</a>
            <pre style="background-color: #2d2d2d; color: #f1f1f1; padding: 15px; border-radius: 5px; white-space: pre-wrap; word-wrap: break-word;"><?php echo htmlspecialchars(file_get_contents($file_path)); ?></pre>
        </div>
    <?php else: ?>
        <table class="data-table" style="width: 100%;">
            <thead>
                <tr>
                    <th>Name</th>
                    <th style="width: 120px;">Size</th>
                    <th style="width: 180px;">Last Modified</th>
                    <th style="width: 180px;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($relative_path !== ''): ?>
                    <tr>
                        <td>
                            <a href="?path=<?php echo urlencode(dirname($relative_path) === '.' ? '' : dirname($relative_path)); ?>">
                                &#128193; .. (Parent Directory)
                            </a>
                        </td>
                        <td>-</td>
                        <td>-</td>
                        <td></td>
                    </tr>
                <?php endif; ?>

                <?php foreach ($directories as $dir): ?>
                    <tr>
                        <td style="font-weight: 500;">
                            <a href="?path=<?php echo urlencode($relative_path . '/' . $dir); ?>">
                                &#128193; <?php echo htmlspecialchars($dir); ?>
                            </a>
                        </td>
                        <td>-</td>
                        <td><?php echo date('Y-m-d H:i:s', filemtime($current_path . '/' . $dir)); ?></td>
                        <td>
                            <a href="?path=<?php echo urlencode($relative_path . '/' . $dir); ?>" class="btn btn-small">Open</a>
                        </td>
                    </tr>
                <?php endforeach; ?>

                <?php foreach ($files as $file): 
                    $file_relative_path = $relative_path ? $relative_path . '/' . $file : $file;
                    $full_file_path = $current_path . '/' . $file;
                ?>
                    <tr>
                        <td>&#128196; <?php echo htmlspecialchars($file); ?></td>
                        <td><?php echo format_file_size(filesize($full_file_path)); ?></td>
                        <td><?php echo date('Y-m-d H:i:s', filemtime($full_file_path)); ?></td>
                        <td>
                            <a href="?action=view&file=<?php echo urlencode($file_relative_path); ?>" class="btn btn-small">View</a>
                            <a href="?action=download&file=<?php echo urlencode($file_relative_path); ?>" class="btn btn-small btn-secondary">Download</a>
                        </td>
                    </tr>
                <?php endforeach; ?>

                <?php if (empty($directories) && empty($files)): ?>
                    <tr>
                        <td colspan="4" style="text-align: center; padding: 20px;">This directory is empty.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<?php require_once '../includes/footer.php'; ?>
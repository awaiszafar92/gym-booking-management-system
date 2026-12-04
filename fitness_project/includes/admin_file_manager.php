<?php
require_once '../db/auth_functions.php';
require_once '../db/db.php';
require_once '../db/message_helper.php';

// --- SECURITY ENFORCEMENT ---
if (check_login('admin') !== true) {
    header("Location: member_login.php");
    exit;
}

$uploads_base_dir = dirname(__DIR__) . '/uploads';
$base_web_path = '/fitness_project/uploads';

// --- Handle File Deletion ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_file') {
    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        set_message('error', 'Invalid CSRF token.');
    } else {
        $file_to_delete = realpath($uploads_base_dir . '/' . $_POST['file']);
        
        // Security Check: Ensure the file is within the uploads directory
        if ($file_to_delete && strpos($file_to_delete, $uploads_base_dir) === 0) {
            if (is_file($file_to_delete)) {
                unlink($file_to_delete);
                set_message('success', 'File deleted successfully.');
            } else {
                set_message('error', 'File not found or is a directory.');
            }
        } else {
            set_message('error', 'Invalid file path. Deletion denied.');
        }
    }
    // Redirect to the same directory view after action
    $redirect_dir = isset($_POST['current_dir']) ? '?dir=' . urlencode($_POST['current_dir']) : '';
    header("Location: admin_file_manager.php" . $redirect_dir);
    exit;
}

$current_dir_param = $_GET['dir'] ?? '';
$current_path = realpath($uploads_base_dir . '/' . $current_dir_param);

// Security Check: Ensure we are still within the uploads directory
if (!$current_path || strpos($current_path, $uploads_base_dir) !== 0) {
    $current_path = $uploads_base_dir;
    $current_dir_param = '';
}

$items = [];
if (is_dir($current_path)) {
    $scan = scandir($current_path);
    foreach ($scan as $item) {
        if ($item === '.' || $item === '..') continue;
        $item_path = $current_path . '/' . $item;
        $items[] = [
            'name' => $item,
            'type' => is_dir($item_path) ? 'dir' : 'file',
            'size' => is_file($item_path) ? filesize($item_path) : 0,
            'modified' => filemtime($item_path)
        ];
    }
}

require_once '../includes/header.php';
?>

<h2>File Manager</h2>

<!-- Breadcrumbs -->
<div style="margin-bottom: 1rem; font-size: 1.1rem;">
    <a href="admin_file_manager.php">Uploads</a>
    <?php
    $path_parts = explode('/', trim($current_dir_param, '/'));
    $built_path = '';
    if (!empty($current_dir_param)) {
        foreach ($path_parts as $part) {
            $built_path .= $part . '/';
            echo ' / <a href="?dir=' . urlencode($built_path) . '">' . htmlspecialchars($part) . '</a>';
        }
    }
    ?>
</div>

<?php display_message(); ?>

<div class="table-responsive">
    <table class="data-table">
        <thead>
            <tr>
                <th>Name</th>
                <th>Type</th>
                <th>Size</th>
                <th>Last Modified</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($items)): ?>
                <tr>
                    <td colspan="5" style="text-align: center;">This directory is empty.</td>
                </tr>
            <?php else: ?>
                <?php foreach ($items as $item): ?>
                    <tr>
                        <td>
                            <?php if ($item['type'] === 'dir'): ?>
                                <a href="?dir=<?php echo urlencode(trim($current_dir_param . '/' . $item['name'], '/')); ?>">
                                    📁 <?php echo htmlspecialchars($item['name']); ?>
                                </a>
                            <?php else: ?>
                                📄 <?php echo htmlspecialchars($item['name']); ?>
                            <?php endif; ?>
                        </td>
                        <td><?php echo ucfirst($item['type']); ?></td>
                        <td><?php echo $item['type'] === 'file' ? round($item['size'] / 1024, 2) . ' KB' : '—'; ?></td>
                        <td><?php echo date('Y-m-d H:i:s', $item['modified']); ?></td>
                        <td>
                            <?php if ($item['type'] === 'file'): ?>
                                <a href="<?php echo $base_web_path . '/' . htmlspecialchars(trim($current_dir_param . '/' . $item['name'], '/')); ?>" target="_blank" class="btn btn-small">View</a>
                                <form action="admin_file_manager.php" method="POST" style="display:inline-block;" onsubmit="return confirm('Are you sure you want to permanently delete this file?');">
                                    <input type="hidden" name="action" value="delete_file">
                                    <input type="hidden" name="file" value="<?php echo htmlspecialchars(trim($current_dir_param . '/' . $item['name'], '/')); ?>">
                                    <input type="hidden" name="current_dir" value="<?php echo htmlspecialchars($current_dir_param); ?>">
                                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                    <button type="submit" class="btn btn-danger btn-small">Delete</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<?php require_once '../includes/footer.php'; ?>
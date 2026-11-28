<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once 'config/database.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

$version_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$version_id || $version_id < 1) {
    http_response_code(404);
    exit('Version not found.');
}

$stmt = $pdo->prepare('
    SELECT dv.file_name, dv.file_path, dv.file_size, dv.document_id, d.title
    FROM document_versions dv
    JOIN documents d ON d.id = dv.document_id
    WHERE dv.id = ?
');
$stmt->execute([$version_id]);
$version = $stmt->fetch();

if (!$version) {
    http_response_code(404);
    exit('Version not found.');
}

$uploads_root = realpath(__DIR__ . '/uploads');
$file_path = realpath(__DIR__ . '/' . $version['file_path']);
if (!$uploads_root || !$file_path || !str_starts_with($file_path, $uploads_root . DIRECTORY_SEPARATOR) || !is_file($file_path)) {
    http_response_code(404);
    exit('File not found.');
}

$log_stmt = $pdo->prepare('
    INSERT INTO activity_logs (user_id, username, action, document_id, document_title, ip_address, user_agent)
    VALUES (?, ?, \'downloaded_version\', ?, ?, ?, ?)
');
$log_stmt->execute([
    $_SESSION['user_id'],
    $_SESSION['username'],
    $version['document_id'],
    $version['title'],
    $_SERVER['REMOTE_ADDR'] ?? '',
    $_SERVER['HTTP_USER_AGENT'] ?? ''
]);

$download_name = str_replace(["\r", "\n"], '', basename($version['file_name']));
header('Content-Description: File Transfer');
header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . addcslashes($download_name, '"\\') . '"');
header('Content-Length: ' . filesize($file_path));
header('Cache-Control: must-revalidate');
header('Pragma: public');

if (ob_get_length()) {
    ob_clean();
}
flush();
readfile($file_path);
exit();

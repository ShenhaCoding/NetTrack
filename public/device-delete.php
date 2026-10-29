<?php
// Handles the Delete button in the delete popup on devices.php.
require __DIR__ . '/../app/bootstrap.php';
$user = require_login();

if (!is_post()) {
    redirect('devices.php');
}
verify_csrf();

$device = find_device((int) ($_POST['id'] ?? 0));
if ($device) {
    delete_device($device['id']);
    log_activity($user['id'], 'deleted', "{$device['name']} deleted");
    record_snapshot();
    flash("{$device['name']} was deleted.");
}

// Go back to the same page of the list (keeps the search and filters)
$return = (string) ($_POST['return'] ?? '');
redirect('devices.php' . (str_starts_with($return, '?') ? $return : ''));

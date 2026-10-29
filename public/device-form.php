<?php
// Add a device (device-form.php) or edit one (device-form.php?id=5).
require __DIR__ . '/../app/bootstrap.php';
$user = require_login();

$id = isset($_GET['id']) ? (int) $_GET['id'] : null;
$device = $id ? find_device($id) : null;
if ($id && !$device) {
    flash('That device no longer exists.', 'error');
    redirect('devices.php');
}

$values = $device ?? [
    'name' => '', 'type' => '', 'ip_address' => '', 'mac_address' => '', 'location' => '',
    'manufacturer' => '', 'notes' => '', 'status' => 'offline', 'auto_check' => 1,
];
$errors = [];

if (is_post()) {
    verify_csrf();
    [$values, $errors] = validate_device($_POST, $device);

    if (!$errors) {
        $savedId = save_device($values, $id);

        if (!$device) {
            log_activity($user['id'], 'added', "{$values['name']} added", $savedId);
        } elseif ($values['status'] !== $device['status']) {
            $label = strtolower(DEVICE_STATUSES[$values['status']]);
            log_activity($user['id'], $values['status'], "{$values['name']} marked $label", $savedId);
        } else {
            log_activity($user['id'], 'updated', "{$values['name']} updated", $savedId);
        }

        $message = "{$values['name']} saved.";
        $pinged = check_device_now($savedId);
        if ($pinged) {
            $message .= ' Ping check: ' . DEVICE_STATUSES[$pinged] . '.';
        }
        record_snapshot();

        flash($message);
        redirect('devices.php');
    }
}

$counts = status_counts();
$pageTitle = $device ? 'Edit Device' : 'Add Device';
$pageSubtitle = $device ? 'Update the details of ' . $device['name'] . '.' : 'Add a new device to your network inventory.';
$activeNav = 'devices';

require ROOT . '/app/views/layout-top.php';
require ROOT . '/app/views/stat-cards.php';

$mode = status_mode($values);
?>
<form class="card" method="post" novalidate>
    <?= csrf_field() ?>
    <div class="card-head">
        <div>
            <h2><?= $device ? 'Edit Device' : 'Add Device' ?></h2>
            <p>Enter the device details below. Fields marked <span class="req">*</span> are required.</p>
        </div>
        <div class="card-actions">
            <a class="btn btn-secondary" href="devices.php">Cancel</a>
            <button class="btn btn-primary" type="submit">Save Device</button>
        </div>
    </div>

    <?php if ($errors): ?>
        <div class="alert" role="alert"><?= icon('alert') ?>Please fix the highlighted fields.</div>
    <?php endif; ?>

    <div class="form-grid">
        <div class="field<?= isset($errors['name']) ? ' has-error' : '' ?>">
            <label for="name">Device name <span class="req">*</span></label>
            <input id="name" name="name" value="<?= e($values['name']) ?>" placeholder="Core Router R-01" maxlength="100" required<?= invalid_attrs($errors, 'name') ?>>
            <?= field_error($errors, 'name') ?>
        </div>

        <div class="field<?= isset($errors['type']) ? ' has-error' : '' ?>">
            <label for="type">Device type <span class="req">*</span></label>
            <select id="type" name="type" required<?= invalid_attrs($errors, 'type') ?>>
                <option value="">Select device type</option>
                <?php foreach (DEVICE_TYPES as $type): ?>
                    <option<?= $values['type'] === $type ? ' selected' : '' ?>><?= $type ?></option>
                <?php endforeach; ?>
            </select>
            <?= field_error($errors, 'type') ?>
        </div>

        <div class="field<?= isset($errors['ip_address']) ? ' has-error' : '' ?>">
            <label for="ip_address">IP address <span class="req">*</span></label>
            <input id="ip_address" name="ip_address" value="<?= e($values['ip_address']) ?>" placeholder="192.168.1.1" required<?= invalid_attrs($errors, 'ip_address') ?>>
            <?= field_error($errors, 'ip_address') ?>
        </div>

        <div class="field<?= isset($errors['mac_address']) ? ' has-error' : '' ?>">
            <label for="mac_address">MAC address</label>
            <input id="mac_address" name="mac_address" value="<?= e($values['mac_address']) ?>" placeholder="00:1A:2B:3C:4D:5E"<?= invalid_attrs($errors, 'mac_address') ?>>
            <?= field_error($errors, 'mac_address') ?>
        </div>

        <div class="field<?= isset($errors['location']) ? ' has-error' : '' ?>">
            <label for="location">Location <span class="req">*</span></label>
            <input id="location" name="location" value="<?= e($values['location']) ?>" placeholder="Server room" maxlength="100" required<?= invalid_attrs($errors, 'location') ?>>
            <?= field_error($errors, 'location') ?>
        </div>

        <div class="field<?= isset($errors['status']) ? ' has-error' : '' ?>">
            <label for="status">Status <span class="req">*</span></label>
            <select id="status" name="status" required aria-describedby="status-hint">
                <?php foreach (STATUS_OPTIONS as $key => $label): ?>
                    <option value="<?= $key ?>"<?= $mode === $key ? ' selected' : '' ?>><?= $label ?></option>
                <?php endforeach; ?>
            </select>
            <p class="field-hint" id="status-hint">Automatic: NetTrack pings the device every minute and sets Online or Offline for you.</p>
            <?= field_error($errors, 'status') ?>
        </div>

        <div class="field<?= isset($errors['manufacturer']) ? ' has-error' : '' ?>">
            <label for="manufacturer">Manufacturer</label>
            <input id="manufacturer" name="manufacturer" value="<?= e($values['manufacturer']) ?>" placeholder="Cisco / TP-Link / Other" list="manufacturers" maxlength="80"<?= invalid_attrs($errors, 'manufacturer') ?>>
            <datalist id="manufacturers">
                <?php foreach (['Cisco', 'TP-Link', 'MikroTik', 'Ubiquiti', 'HP', 'Dell', 'Lenovo', 'Acer', 'Epson', 'Brother', 'Canon'] as $maker): ?>
                    <option value="<?= $maker ?>">
                <?php endforeach; ?>
            </datalist>
            <?= field_error($errors, 'manufacturer') ?>
        </div>

        <div class="field<?= isset($errors['notes']) ? ' has-error' : '' ?>">
            <label for="notes">Notes</label>
            <textarea id="notes" name="notes" rows="1" placeholder="Optional notes about this device" maxlength="1000"<?= invalid_attrs($errors, 'notes') ?>><?= e($values['notes']) ?></textarea>
            <?= field_error($errors, 'notes') ?>
        </div>
    </div>
</form>
<?php require ROOT . '/app/views/layout-bottom.php'; ?>

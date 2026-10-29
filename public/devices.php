<?php
require __DIR__ . '/../app/bootstrap.php';
$user = require_login();

$filters = [
    'q'      => trim($_GET['q'] ?? ''),
    'status' => $_GET['status'] ?? '',
    'type'   => $_GET['type'] ?? '',
];
$result = search_devices($filters, (int) ($_GET['page'] ?? 1), (int) config('devices_per_page'));
$counts = status_counts();
$filtered = $filters['q'] !== '' || $filters['status'] !== '' || $filters['type'] !== '';

$pageTitle = 'Devices';
$pageSubtitle = 'Add, search and manage the devices on your network.';
$activeNav = 'devices';
$showSearch = true;
$pageScripts = ['devices.js', 'live.js'];

require ROOT . '/app/views/layout-top.php';
require ROOT . '/app/views/stat-cards.php';
?>
<section class="card">
    <div class="card-head">
        <div>
            <h2>Device Inventory</h2>
            <p>Routers, switches, access points, servers, PCs and printers.</p>
        </div>
        <a class="btn btn-primary" href="device-form.php"><?= icon('plus') ?>Add device</a>
    </div>

    <form class="filters" method="get" data-auto-submit>
        <?php if ($filters['q'] !== ''): ?>
            <input type="hidden" name="q" value="<?= e($filters['q']) ?>">
        <?php endif; ?>
        <label>
            Status
            <select name="status">
                <option value="">All statuses</option>
                <?php foreach (DEVICE_STATUSES as $key => $label): ?>
                    <option value="<?= $key ?>"<?= $filters['status'] === $key ? ' selected' : '' ?>><?= $label ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>
            Type
            <select name="type">
                <option value="">All types</option>
                <?php foreach (DEVICE_TYPES as $type): ?>
                    <option<?= $filters['type'] === $type ? ' selected' : '' ?>><?= $type ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <?php if ($filtered): ?>
            <a href="devices.php">Clear filters</a>
        <?php endif; ?>
        <p class="filters-count">
            <?php if ($result['total']): ?>
                Showing <?= $result['from'] ?>–<?= $result['to'] ?> of <?= $result['total'] ?> device<?= $result['total'] === 1 ? '' : 's' ?>
            <?php endif; ?>
        </p>
    </form>

    <?php if ($result['rows']): ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>Device</th>
                    <th>Type</th>
                    <th>IP address</th>
                    <th>Location</th>
                    <th>Status</th>
                    <th>Last checked</th>
                    <th class="col-actions">Actions</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($result['rows'] as $device): ?>
                    <tr data-device-id="<?= $device['id'] ?>" data-device="<?= e(json_encode(device_for_js($device))) ?>">
                        <td><strong><?= e($device['name']) ?></strong></td>
                        <td><?= e($device['type']) ?></td>
                        <td class="mono"><?= e($device['ip_address']) ?></td>
                        <td><?= e($device['location']) ?></td>
                        <td><?= status_badge($device['status']) ?></td>
                        <td class="muted" data-last-checked><?= e(last_checked_label($device)) ?></td>
                        <td class="col-actions">
                            <button class="icon-btn" type="button" data-menu-toggle aria-haspopup="menu" aria-expanded="false" aria-label="Actions for <?= e($device['name']) ?>"><?= icon('more') ?></button>
                            <div class="menu" role="menu" hidden>
                                <button type="button" role="menuitem" data-view-device><?= icon('eye') ?>View</button>
                                <a role="menuitem" href="device-form.php?id=<?= $device['id'] ?>"><?= icon('edit') ?>Edit</a>
                                <button type="button" role="menuitem" class="danger" data-delete-device><?= icon('trash') ?>Delete</button>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($result['pages'] > 1): ?>
            <nav class="pagination" aria-label="Pages">
                <?php if ($result['page'] > 1): ?>
                    <a class="page-link" href="<?= e(url_with(['page' => $result['page'] - 1])) ?>" aria-label="Previous page"><?= icon('chevron-left') ?></a>
                <?php else: ?>
                    <span class="page-link is-disabled"><?= icon('chevron-left') ?></span>
                <?php endif; ?>

                <?php foreach (page_numbers($result['page'], $result['pages']) as $n): ?>
                    <?php if ($n === null): ?>
                        <span class="page-gap">…</span>
                    <?php elseif ($n === $result['page']): ?>
                        <span class="page-link is-current" aria-current="page"><?= $n ?></span>
                    <?php else: ?>
                        <a class="page-link" href="<?= e(url_with(['page' => $n])) ?>"><?= $n ?></a>
                    <?php endif; ?>
                <?php endforeach; ?>

                <?php if ($result['page'] < $result['pages']): ?>
                    <a class="page-link" href="<?= e(url_with(['page' => $result['page'] + 1])) ?>" aria-label="Next page"><?= icon('chevron-right') ?></a>
                <?php else: ?>
                    <span class="page-link is-disabled"><?= icon('chevron-right') ?></span>
                <?php endif; ?>
            </nav>
        <?php endif; ?>

    <?php elseif ($filtered): ?>
        <div class="empty">
            <?= icon('search-x') ?>
            <h3>No devices found</h3>
            <p>Try a different search or clear the filters.</p>
            <a class="btn btn-secondary" href="devices.php">Clear filters</a>
        </div>
    <?php else: ?>
        <div class="empty">
            <?= icon('devices') ?>
            <h3>No devices yet</h3>
            <p>Add your first router, switch or PC to start tracking it.</p>
            <a class="btn btn-primary" href="device-form.php"><?= icon('plus') ?>Add device</a>
        </div>
    <?php endif; ?>
</section>

<dialog class="modal" id="view-modal" aria-labelledby="view-title">
    <button class="icon-btn modal-close" type="button" data-close-modal aria-label="Close"><?= icon('x') ?></button>
    <div class="modal-icon modal-icon-view"><?= icon('eye') ?></div>
    <h2 id="view-title">View Device</h2>
    <dl class="details">
        <dt>Device</dt><dd data-field="name"></dd>
        <dt>Type</dt><dd data-field="type"></dd>
        <dt>IP address</dt><dd data-field="ip_address"></dd>
        <dt>MAC address</dt><dd data-field="mac_address"></dd>
        <dt>Location</dt><dd data-field="location"></dd>
        <dt>Status</dt><dd><span data-field="status"></span></dd>
        <dt>Status check</dt><dd data-field="monitoring"></dd>
        <dt>Last checked</dt><dd data-field="last_checked"></dd>
        <dt>Manufacturer</dt><dd data-field="manufacturer"></dd>
        <dt>Notes</dt><dd data-field="notes"></dd>
        <dt>Added</dt><dd data-field="added"></dd>
    </dl>
    <div class="modal-actions">
        <button class="btn btn-secondary" type="button" data-close-modal>Close</button>
        <a class="btn btn-primary" href="#" data-field="edit_url"><?= icon('edit') ?>Edit device</a>
    </div>
</dialog>

<dialog class="modal" id="delete-modal" aria-labelledby="delete-title">
    <form method="post" action="device-delete.php">
        <?= csrf_field() ?>
        <input type="hidden" name="id" data-field="id">
        <input type="hidden" name="return" value="<?= e(url_with([])) ?>">
        <button class="icon-btn modal-close" type="button" data-close-modal aria-label="Close"><?= icon('x') ?></button>
        <div class="modal-icon modal-icon-delete"><?= icon('trash') ?></div>
        <h2 id="delete-title">Delete Device</h2>
        <p class="modal-sub">Are you sure you want to delete this device? This can't be undone.</p>
        <dl class="details">
            <dt>Device</dt><dd data-field="name"></dd>
            <dt>Type</dt><dd data-field="type"></dd>
            <dt>IP address</dt><dd data-field="ip_address"></dd>
            <dt>Location</dt><dd data-field="location"></dd>
        </dl>
        <div class="modal-actions modal-actions-split">
            <button class="btn btn-secondary" type="button" data-close-modal>Cancel</button>
            <button class="btn btn-danger" type="submit"><?= icon('trash') ?>Delete</button>
        </div>
    </form>
</dialog>
<?php require ROOT . '/app/views/layout-bottom.php'; ?>

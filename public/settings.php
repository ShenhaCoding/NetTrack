<?php
// Settings with three tabs: About, Accounts and Credits (settings.php?tab=accounts).
require __DIR__ . '/../app/bootstrap.php';
$user = require_login();

$tabs = [
    'about'    => ['About', 'info', 'version system information'],
    'accounts' => ['Accounts', 'user', 'profile username email password security'],
    'credits'  => ['Credits', 'users', 'team developers group members'],
];
$tab = isset($tabs[$_GET['tab'] ?? '']) ? $_GET['tab'] : 'about';

$profile = ['username' => $user['username'], 'email' => $user['email']];
$profileErrors = [];
$passwordErrors = [];

if (is_post()) {
    verify_csrf();
    $tab = 'accounts';

    if (($_POST['action'] ?? '') === 'profile') {
        [$profile, $profileErrors] = validate_profile($_POST, $user['id']);
        if (!$profileErrors) {
            update_profile($user['id'], $profile);
            flash('Profile saved.');
            redirect('settings.php?tab=accounts');
        }
    } else {
        $passwordErrors = change_password($user['id'], $_POST);
        if (!$passwordErrors) {
            flash('Password updated.');
            redirect('settings.php?tab=accounts');
        }
    }
}

$team = [
    ['Anna Mhecaella Abante', 'UI/UX Web Designer'],
    ['Charmine Gunio', 'Frontend Developer'],
    ['Angielyn Ann Luable', 'Backend Developer'],
];

$tabTitle = 'Settings';
$pageTitle = 'Settings';
$pageSubtitle = 'Manage your system preferences and account settings.';
$headingIcon = 'settings';
$activeNav = 'settings';

require ROOT . '/app/views/layout-top.php';
?>
<div class="settings-grid">
    <aside class="card settings-nav">
        <div class="search">
            <?= icon('search') ?>
            <input type="search" placeholder="Find a setting..." aria-label="Find a setting" data-filter-input=".settings-link">
        </div>
        <nav aria-label="Settings">
            <?php foreach ($tabs as $key => [$label, $iconName, $keywords]): ?>
                <a class="settings-link<?= $tab === $key ? ' is-active' : '' ?>" href="?tab=<?= $key ?>" data-keywords="<?= $keywords ?>"<?= $tab === $key ? ' aria-current="page"' : '' ?>>
                    <?= icon($iconName) ?><?= $label ?>
                </a>
            <?php endforeach; ?>
        </nav>
    </aside>

    <section class="card">
        <?php if ($tab === 'about'): ?>
            <h2 class="settings-title">About NetTrack</h2>
            <div class="about-grid">
                <div class="panel">
                    <div class="about-brand">
                        <span class="about-logo"><?= logo_svg() ?></span>
                        <div>
                            <strong>NetTrack</strong>
                            <small>Network Device Monitoring &amp; Management System</small>
                        </div>
                    </div>
                    <p class="about-text">
                        NetTrack is a web-based system designed to help network administrators monitor and manage
                        network devices in one centralized platform. It provides an easy way to track device
                        information, check statuses, and view network reports.
                    </p>
                </div>
                <dl class="panel info-list">
                    <dt>Version</dt><dd>1.0</dd>
                    <dt>System</dt><dd>NetTrack</dd>
                    <dt>Track</dt><dd>Networking Technology</dd>
                    <dt>Developer</dt><dd>Group 12</dd>
                    <dt>Published</dt><dd>2026</dd>
                </dl>
            </div>
            <div class="panel banner">
                <div>
                    <h3>Smart Network Management</h3>
                    <p>Keep your devices organized. Stay connected.</p>
                </div>
                <?= network_art('light') ?>
            </div>

        <?php elseif ($tab === 'accounts'): ?>
            <h2 class="settings-title">Account Settings</h2>
            <div class="account-grid">
                <form class="panel" method="post" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="profile">
                    <h3>Profile Information</h3>
                    <div class="profile-head">
                        <span class="avatar avatar-lg"><?= e(strtoupper($user['username'][0])) ?></span>
                        <div>
                            <strong><?= e(display_name($user)) ?></strong>
                            <p class="muted"><?= e($user['role']) ?></p>
                        </div>
                    </div>
                    <div class="field<?= isset($profileErrors['username']) ? ' has-error' : '' ?>">
                        <label for="username">Username</label>
                        <input id="username" name="username" value="<?= e($profile['username']) ?>" autocomplete="username"<?= invalid_attrs($profileErrors, 'username') ?>>
                        <?= field_error($profileErrors, 'username') ?>
                    </div>
                    <div class="field<?= isset($profileErrors['email']) ? ' has-error' : '' ?>">
                        <label for="email">Email address</label>
                        <input id="email" name="email" type="email" value="<?= e($profile['email']) ?>" autocomplete="email"<?= invalid_attrs($profileErrors, 'email') ?>>
                        <?= field_error($profileErrors, 'email') ?>
                    </div>
                    <div class="field">
                        <label for="role">Role</label>
                        <input id="role" value="<?= e($user['role']) ?>" readonly>
                    </div>
                    <button class="btn btn-primary" type="submit">Save Changes</button>
                </form>

                <form class="panel" method="post" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="password">
                    <h3>Change Password</h3>
                    <?php foreach (['current_password' => 'Current password', 'new_password' => 'New password', 'confirm_password' => 'Confirm new password'] as $name => $label): ?>
                        <div class="field<?= isset($passwordErrors[$name]) ? ' has-error' : '' ?>">
                            <label for="<?= $name ?>"><?= $label ?></label>
                            <div class="password-field">
                                <input id="<?= $name ?>" name="<?= $name ?>" type="password"
                                       autocomplete="<?= $name === 'current_password' ? 'current-password' : 'new-password' ?>"<?= invalid_attrs($passwordErrors, $name) ?>>
                                <button class="icon-btn" type="button" data-toggle-password aria-label="Show password"><?= icon('eye') ?></button>
                            </div>
                            <?= field_error($passwordErrors, $name) ?>
                        </div>
                    <?php endforeach; ?>
                    <button class="btn btn-primary" type="submit">Update Password</button>
                </form>
            </div>
            <p class="note"><?= icon('info') ?>Keep your account secure. Use a strong password and don't share your login details.</p>

        <?php else: ?>
            <h2 class="settings-title">Credits</h2>
            <p class="settings-subtitle">Meet the team behind NetTrack</p>
            <div class="panel">
                <div class="credits-head">
                    <?= icon('users') ?>
                    <strong>Developed by</strong>
                    <small>Group 12</small>
                </div>
                <div class="credits-grid">
                    <?php foreach ($team as [$name, $role]): ?>
                        <div class="person">
                            <span class="avatar"><?= icon('user') ?></span>
                            <strong><?= e($name) ?></strong>
                            <span><?= e($role) ?></span>
                            <span>3rd Year BSIT Student</span>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="credits-footer">
                    Together, we build a better system.
                    <?= icon('heart') ?>
                </div>
            </div>
        <?php endif; ?>
    </section>
</div>
<?php require ROOT . '/app/views/layout-bottom.php'; ?>

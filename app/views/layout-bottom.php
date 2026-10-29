<?php
// End of every signed-in page: the account popup and the scripts.
// Set $pageScripts (e.g. ['devices.js']) to load extra files from assets/js/.
?>
    </main>
</div>

<dialog class="modal" id="profile-modal" aria-labelledby="profile-title">
    <button class="icon-btn modal-close" type="button" data-close-modal aria-label="Close"><?= icon('x') ?></button>
    <div class="profile-head">
        <span class="avatar avatar-lg"><?= e(strtoupper($user['username'][0])) ?></span>
        <div>
            <h2 id="profile-title"><?= e(display_name($user)) ?></h2>
            <p><?= e($user['role']) ?></p>
        </div>
    </div>
    <dl class="details">
        <dt>Username</dt><dd><?= e($user['username']) ?></dd>
        <dt>Email</dt><dd><?= e($user['email']) ?></dd>
    </dl>
    <div class="modal-actions">
        <a class="btn btn-secondary" href="settings.php?tab=accounts"><?= icon('user') ?>Account settings</a>
        <form method="post" action="logout.php">
            <?= csrf_field() ?>
            <button class="btn btn-primary" type="submit"><?= icon('logout') ?>Log out</button>
        </form>
    </div>
</dialog>

<script src="assets/js/app.js"></script>
<?php foreach ($pageScripts ?? [] as $script): ?>
    <script src="assets/js/<?= e($script) ?>"></script>
<?php endforeach; ?>
</body>
</html>

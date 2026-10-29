<?php
require __DIR__ . '/../app/bootstrap.php';

if (is_post()) {
    verify_csrf();
    logout();
    session_start();
    flash('You have been logged out.');
    redirect('login.php');
}

redirect('dashboard.php');

<?php
require_once __DIR__ . '/includes/bootstrap.php';

if ($user = current_user()) {
    redirect(dashboard_for_role($user['role']));
}
redirect('/login.php');

<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';

$role = ($_GET['role'] ?? '') === 'admin' ? 'admin' : 'student';
redirect('auth/forgot_password.php?role=' . $role);

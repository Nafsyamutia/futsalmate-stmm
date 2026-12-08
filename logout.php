<?php
declare(strict_types=1);

require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/helpers/auth.php';

logout_user();
session_start();
set_flash('info', 'Berhasil Keluar', 'Sesi Anda telah diakhiri dengan aman.');
redirect('login.php');

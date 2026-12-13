<?php
require_once 'config/koneksi.php';

// object Auth: session_unset() + session_destroy()
$auth->logout();

set_flash('success', 'Anda berhasil logout.');
redirect('login.php');

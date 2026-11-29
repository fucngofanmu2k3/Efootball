<?php
session_start();

$tab = $_GET['tab'] ?? '';

if ($tab === 'register') {
    header('Location: register.php');
} else {
    header('Location: login.php');
}
exit;

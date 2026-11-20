<?php
require dirname(__DIR__) . '/src/bootstrap.php';
global $USER;

if(empty($USER)) {
    header('Location: /login.php');
    exit;
} else {
    header('Location: /dashboard.php');
    exit;
}